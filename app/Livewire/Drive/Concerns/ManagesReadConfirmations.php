<?php

namespace App\Livewire\Drive\Concerns;

use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentActivity;
use App\Models\DocumentReadConfirmation;
use App\Models\DocumentReadRequest;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ReadConfirmationRequested;
use App\Services\ReadConfirmations;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;

/**
 * Asking people to confirm they've read a file, and confirming it.
 */
trait ManagesReadConfirmations
{
    public ?int $readersDocumentId = null;

    public string $newReaderUserId = '';

    public string $newReaderTeamId = '';

    public string $readersNotice = '';

    public bool $showToRead = false;

    /**
     * Files this person has been asked to read and hasn't confirmed yet.
     */
    #[Computed]
    public function documentsToRead(): Collection
    {
        $user = Auth::user();

        return Document::query()
            ->withoutContent()
            ->awaitingReadingBy($user)
            ->with('folder')
            ->orderBy('original_name')
            ->get()
            ->filter(fn (Document $document) => $user->can('view', $document))
            ->values();
    }

    #[Computed]
    public function previewConfirmation(): ?DocumentReadConfirmation
    {
        return $this->previewDocument?->readConfirmations()
            ->where('user_id', Auth::id())
            ->where('version_number', $this->previewDocument->current_version)
            ->first();
    }

    public function openToRead(): void
    {
        $this->resetErrorBag('read');
        $this->showToRead = true;
    }

    public function closeToRead(): void
    {
        $this->showToRead = false;
    }

    public function confirmRead(int $id): void
    {
        $this->resetErrorBag('read');

        $document = Document::findOrFail($id);
        $user = Auth::user();

        Gate::authorize('view', $document);

        // Already confirmed, or no longer asked to, e.g. in another tab.
        if (! Document::whereKey($id)->awaitingReadingBy($user)->exists()) {
            unset($this->documentsToRead, $this->previewConfirmation);

            return;
        }

        $opened = DocumentAccess::where('document_id', $id)
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $document->inUseSince()->startOfSecond())
            ->exists();

        if (! $opened) {
            $this->addError('read', "Open \"{$document->original_name}\" first, then confirm that you've read it.");

            return;
        }

        $document->readConfirmations()->firstOrCreate(
            ['user_id' => $user->id, 'version_number' => $document->current_version],
            ['user_name' => $user->name],
        );

        $this->logReading($document, DocumentActivity::ACTION_READ_CONFIRMED);

        unset($this->documentsToRead, $this->previewConfirmation, $this->menuItems);

        if ($this->documentsToRead->isEmpty()) {
            $this->showToRead = false;
        }
    }

    #[Computed]
    public function readersDocument(): ?Document
    {
        return $this->readersDocumentId ? Document::find($this->readersDocumentId) : null;
    }

    #[Computed]
    public function readRequests(): Collection
    {
        return $this->readersDocument?->readRequests()->with(['user', 'team'])->get() ?? collect();
    }

    /**
     * Everyone who has to confirm the file, those who haven't yet first.
     */
    #[Computed]
    public function readers(): Collection
    {
        $document = $this->readersDocument;

        if (! $document) {
            return collect();
        }

        $confirmations = $document->readConfirmations()->where('version_number', $document->current_version)->get()->keyBy('user_id');

        return $document->requiredReaders()
            ->map(fn (User $person) => [
                'user' => $person,
                'confirmed_at' => $confirmations->get($person->id)?->created_at,
                'has_access' => $person->can('view', $document),
            ])
            ->sortBy(fn (array $reader) => $reader['confirmed_at'] !== null)
            ->values();
    }

    public function openReaders(int $id): void
    {
        Gate::authorize('requestReading', Document::findOrFail($id));

        $this->reset('newReaderUserId', 'newReaderTeamId', 'readersNotice');
        $this->resetErrorBag(['newReaderUserId', 'newReaderTeamId']);
        $this->readersDocumentId = $id;
    }

    public function closeReaders(): void
    {
        $this->readersDocumentId = null;
    }

    public function addReader(): void
    {
        $document = $this->authorizedReadersDocument();

        $this->validate(
            ['newReaderUserId' => ['required', 'integer', 'exists:users,id']],
            ['newReaderUserId.required' => 'Choose a person first.'],
        );

        $person = User::findOrFail($this->newReaderUserId);

        if ($person->id === $document->user_id) {
            $this->addError('newReaderUserId', "{$person->name} owns this file, so there's no need to confirm it.");

            return;
        }

        if ($person->isSuspended() || ! $person->can('view', $document)) {
            $this->addError('newReaderUserId', "{$person->name} can't open this file. Give them access to the folder first.");

            return;
        }

        $this->requestReading($document, ['user_id' => $person->id], collect([$person]));
        $this->newReaderUserId = '';
    }

    public function addReaderTeam(): void
    {
        $document = $this->authorizedReadersDocument();

        $this->validate(
            ['newReaderTeamId' => ['required', 'integer', 'exists:teams,id']],
            ['newReaderTeamId.required' => 'Choose a team first.'],
        );

        $team = Team::with('members')->findOrFail($this->newReaderTeamId);

        $this->requestReading($document, ['team_id' => $team->id], $team->members);
        $this->newReaderTeamId = '';
    }

    public function removeReadRequest(int $id): void
    {
        $document = $this->authorizedReadersDocument();

        $document->readRequests()->whereKey($id)->delete();
        $this->readersNotice = '';

        $this->forgetReaders();
    }

    public function remindReaders(): void
    {
        $document = $this->authorizedReadersDocument();
        $limiter = "remind-readers:{$document->id}:{$document->current_version}";

        if (RateLimiter::tooManyAttempts($limiter, 1)) {
            $this->readersNotice = 'A reminder was already sent in the last 24 hours.';

            return;
        }

        $told = app(ReadConfirmations::class)->notifyWaiting($document, ReadConfirmationRequested::REASON_REMINDER);

        if ($told > 0) {
            RateLimiter::hit($limiter, 24 * 60 * 60);
            $this->readersNotice = $told === 1 ? 'Reminder sent to 1 person.' : "Reminder sent to {$told} people.";
        }
    }

    protected function authorizedReadersDocument(): Document
    {
        $document = Document::findOrFail($this->readersDocumentId);
        Gate::authorize('requestReading', $document);

        return $document;
    }

    /**
     * @param  array<string, int>  $subject
     * @param  Collection<int, User>  $people
     */
    protected function requestReading(Document $document, array $subject, Collection $people): void
    {
        $request = DocumentReadRequest::firstOrCreate(['document_id' => $document->id, ...$subject], ['requested_by' => Auth::id()]);

        $this->forgetReaders();

        if (! $request->wasRecentlyCreated) {
            $this->readersNotice = 'They were already asked.';

            return;
        }

        $told = app(ReadConfirmations::class)->notifyWaiting($document, ReadConfirmationRequested::REASON_REQUEST, Auth::user(), $people);
        $this->readersNotice = $told === 1 ? 'Asked 1 person.' : "Asked {$told} people.";

        $this->logReading($document, DocumentActivity::ACTION_READ_REQUESTED);
    }

    protected function forgetReaders(): void
    {
        unset($this->readRequests, $this->readers, $this->documentsToRead);
    }

    protected function logReading(Document $document, string $action): void
    {
        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => $action,
            'user_id' => Auth::id(),
        ]);
    }
}
