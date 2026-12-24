<?php

namespace App\Livewire\Admin;

use App\Models\DocumentActivity;
use App\Models\DocumentReview;
use App\Models\FolderPermissionActivity;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class AuditLog extends Component
{
    public const PER_SOURCE_LIMIT = 100;

    public string $type = '';

    public string $actorId = '';

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    #[Computed]
    public function entries()
    {
        $entries = collect();

        if ($this->type === '' || $this->type === 'file') {
            $entries = $entries->concat(
                DocumentActivity::with('user')->latest()->limit(self::PER_SOURCE_LIMIT)->get()->map($this->fromFileActivity(...))
            );
        }

        if ($this->type === '' || $this->type === 'permission') {
            $entries = $entries->concat(
                FolderPermissionActivity::with(['folder', 'actor'])->latest()->limit(self::PER_SOURCE_LIMIT)->get()->map($this->fromPermissionActivity(...))
            );
        }

        if ($this->type === '' || $this->type === 'approval') {
            $entries = $entries->concat(
                DocumentReview::with(['folder', 'uploader', 'reviewer'])->latest()->limit(self::PER_SOURCE_LIMIT)->get()->map($this->fromReview(...))
            );
        }

        if ($this->type === '' || $this->type === 'login') {
            $entries = $entries->concat(
                LoginActivity::with('user')->latest()->limit(self::PER_SOURCE_LIMIT)->get()->map($this->fromLogin(...))
            );
        }

        return $entries
            ->when($this->actorId !== '', fn ($items) => $items->filter(
                fn (array $entry) => (string) $entry['actor_id'] === $this->actorId
            ))
            ->when(trim($this->search) !== '', function ($items) {
                $term = mb_strtolower(trim($this->search));

                return $items->filter(fn (array $entry) => str_contains(mb_strtolower($entry['summary']), $term));
            })
            ->sortByDesc('created_at')
            ->values()
            ->take(150);
    }

    #[Computed]
    public function actors()
    {
        return User::query()->orderBy('name')->get();
    }

    public function exportCsv(): StreamedResponse
    {
        $entries = $this->entries;

        return response()->streamDownload(function () use ($entries) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Type', 'Event', 'Summary', 'Actor', 'When']);

            foreach ($entries as $entry) {
                fputcsv($handle, [
                    ucfirst($entry['type']),
                    $entry['badge'],
                    $entry['summary'],
                    $entry['actor_name'],
                    $entry['created_at']->toDateTimeString(),
                ]);
            }

            fclose($handle);
        }, 'audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function fromFileActivity(DocumentActivity $activity): array
    {
        return [
            'type' => 'file',
            'badge' => $activity->label(),
            'color' => match ($activity->action) {
                'uploaded', 'reviewed' => 'green',
                'deleted', 'made_obsolete' => 'red',
                'versioned' => 'amber',
                default => 'primary',
            },
            'summary' => "{$activity->document_name} — {$activity->label()} in ".($activity->folder?->name ?? 'Drive root').($activity->note ? " ({$activity->note})" : ''),
            'actor_id' => $activity->user_id,
            'actor_name' => $activity->user->name ?? 'Deleted user',
            'created_at' => $activity->created_at,
        ];
    }

    protected function fromPermissionActivity(FolderPermissionActivity $activity): array
    {
        return [
            'type' => 'permission',
            'badge' => ucfirst($activity->action),
            'color' => match ($activity->action) {
                'granted' => 'green',
                'revoked' => 'red',
                default => 'amber',
            },
            'summary' => $activity->summary().' ('.($activity->folder?->name ?? 'a deleted folder').')',
            'actor_id' => $activity->actor_id,
            'actor_name' => $activity->actor->name ?? 'Deleted user',
            'created_at' => $activity->created_at,
        ];
    }

    protected function fromReview(DocumentReview $review): array
    {
        return [
            'type' => 'approval',
            'badge' => ucfirst($review->decision),
            'color' => $review->isApproved() ? 'green' : 'red',
            'summary' => $review->document_name.($review->version_number > 1 ? " (version {$review->version_label})" : '')." — {$review->reviewer?->name} ".$review->decision.' '.($review->uploader?->name ? "{$review->uploader->name}'s upload" : 'an upload'),
            'actor_id' => $review->reviewer_id,
            'actor_name' => $review->reviewer->name ?? 'Deleted user',
            'created_at' => $review->created_at,
        ];
    }

    protected function fromLogin(LoginActivity $login): array
    {
        return [
            'type' => 'login',
            'badge' => 'Login',
            'color' => 'primary',
            'summary' => ($login->user->name ?? 'Deleted user').' logged in from '.($login->ip_address ?? 'an unknown address'),
            'actor_id' => $login->user_id,
            'actor_name' => $login->user->name ?? 'Deleted user',
            'created_at' => $login->created_at,
        ];
    }

    public function render()
    {
        return view('livewire.admin.audit-log');
    }
}
