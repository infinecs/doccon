<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\ShareLink;
use App\Models\User;
use App\Services\ControlledCopies;
use App\Services\DocumentZip;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ShareController extends Controller
{
    public function show(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->with(['document', 'folder', 'creator'])->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');

        if ($redirect = $this->guardPrivate($link)) {
            return $redirect;
        }

        if (! $this->isUnlocked($request, $link)) {
            if (! Auth::check()) {
                // Bring them back here if they choose to log in instead.
                redirect()->setIntendedUrl(route('share.show', $token));
            }

            return view('share.password', ['link' => $link]);
        }

        if ($link->document) {
            return view('share.show', ['link' => $link]);
        }

        $folder = $this->sharedFolder($link, $request->integer('folder') ?: null);
        abort_unless($folder, 404);

        return view('share.folder', [
            'link' => $link,
            'folder' => $folder,
            'trail' => $this->trail($link, $folder),
            'folders' => $this->visibleChildren($link, $folder),
            'documents' => Document::query()
                ->withoutContent()
                ->where('folder_id', $folder->id)
                ->published()
                ->orderBy('original_name')
                ->get(),
        ]);
    }

    /**
     * Open one file from a shared folder in the browser: images, PDFs and text. Other
     * kinds of file are downloaded instead.
     */
    public function viewFile(Request $request, string $token, int $document)
    {
        [$link, $file] = $this->sharedFile($request, $token, $document);

        if (! $link instanceof ShareLink) {
            return $link;
        }

        $kind = $file->previewKind();
        $inline = in_array($kind, ['pdf', 'text'], true)
            || ($kind === 'image' && $file->mime_type !== 'image/svg+xml');

        if (! $inline) {
            return redirect()->route('share.files.download', [$token, $file->id]);
        }

        $link->recordAccess();

        return app(ControlledCopies::class)->preview($file, $this->readerName($link));
    }

    public function downloadFile(Request $request, string $token, int $document)
    {
        [$link, $file] = $this->sharedFile($request, $token, $document);

        if (! $link instanceof ShareLink) {
            return $link;
        }

        $link->recordAccess();

        return app(ControlledCopies::class)->download($file, $this->readerName($link));
    }

    /**
     * Who to name in the watermark. Somebody without an account is only known by whose link
     * they used.
     */
    protected function readerName(ShareLink $link): string
    {
        return match (true) {
            Auth::check() => ControlledCopies::readerName(Auth::user()),
            $link->creator !== null => 'a guest, shared by '.ControlledCopies::readerName($link->creator),
            default => 'a guest',
        };
    }

    /**
     * The link and the requested file, when the file is an approved document inside the
     * shared folder that the visitor may see. Otherwise the response to send instead.
     *
     * @return array{0: ShareLink|Response, 1: ?Document}
     */
    protected function sharedFile(Request $request, string $token, int $documentId): array
    {
        $link = ShareLink::where('token', $token)->with(['folder', 'creator'])->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');
        abort_unless($link->folder, 404);

        if ($redirect = $this->guardPrivate($link)) {
            return [$redirect, null];
        }

        if (! $this->isUnlocked($request, $link)) {
            return [redirect()->route('share.show', $token), null];
        }

        $document = Document::query()
            ->withoutContent()
            ->whereKey($documentId)
            ->published()
            ->firstOrFail();

        abort_unless($document->folder_id !== null && $this->sharedFolder($link, $document->folder_id), 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return [$link, $document];
    }

    /**
     * The shared folder itself (no id), or a folder somewhere inside it that the link
     * reaches. Subfolders with their own access list are only reachable if the person
     * who shared the link can open them, the same rule as the zip download.
     */
    protected function sharedFolder(ShareLink $link, ?int $folderId): ?Folder
    {
        $root = $link->folder;

        if ($folderId === null || $folderId === $root->id) {
            return $root;
        }

        $folder = Folder::find($folderId);
        $step = $folder;

        for ($depth = 0; $step !== null && $depth < 100; $depth++) {
            if ($step->id === $root->id) {
                return $folder;
            }

            if (! $this->sharerCanOpen($link, $step)) {
                return null;
            }

            $step = $step->parent;
        }

        return null;
    }

    protected function sharerCanOpen(ShareLink $link, Folder $folder): bool
    {
        $restricted = $folder->permissions_exists ?? $folder->permissions()->exists();

        return ! $restricted || ($link->creator !== null && $folder->userHasAccess($link->creator));
    }

    /** @return Collection<int, Folder> */
    protected function visibleChildren(ShareLink $link, Folder $folder)
    {
        return Folder::query()
            ->where('parent_id', $folder->id)
            ->withExists('permissions')
            ->withCount(['documents' => fn ($query) => $query->published()])
            ->orderBy('name')
            ->get()
            ->filter(fn (Folder $child) => $this->sharerCanOpen($link, $child))
            ->values();
    }

    /**
     * Folders from the shared folder down to the current one, for the breadcrumbs.
     *
     * @return array<int, Folder>
     */
    protected function trail(ShareLink $link, Folder $folder): array
    {
        $trail = [];

        for ($step = $folder; $step !== null; $step = $step->parent) {
            array_unshift($trail, $step);

            if ($step->id === $link->folder->id) {
                break;
            }
        }

        return $trail;
    }

    public function unlock(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');

        $request->validate(['password' => ['required', 'string']]);

        $throttleKey = "share-unlock|{$link->id}|{$request->ip()}";

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'password' => 'Too many attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        if (! $link->verifyPassword($request->string('password'))) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['password' => 'Incorrect password.']);
        }

        RateLimiter::clear($throttleKey);

        $request->session()->put("share_unlocked_{$token}", $link->unlockFingerprint());

        return redirect()->route('share.show', $token);
    }

    public function download(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->with(['document', 'folder', 'creator'])->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');

        if ($redirect = $this->guardPrivate($link)) {
            return $redirect;
        }

        if (! $this->isUnlocked($request, $link)) {
            return redirect()->route('share.show', $token);
        }

        $link->recordAccess();

        if ($link->document) {
            $document = $link->document;
            abort_unless(Storage::disk('local')->exists($document->path), 404);

            return app(ControlledCopies::class)->download($document, $this->readerName($link));
        }

        $folder = $this->sharedFolder($link, $request->integer('folder') ?: null);
        abort_unless($folder, 404);

        $zip = new DocumentZip($this->readerName($link));
        $this->addFolderToZip($zip, $folder, $folder->name, $link->creator);

        return $zip->download($folder->name.'.zip');
    }

    /**
     * A subfolder with its own access list is only included if the person who shared
     * the link can open it themselves.
     */
    protected function addFolderToZip(DocumentZip $zip, Folder $folder, string $path, ?User $sharedBy): void
    {
        $zip->addFolder($path);

        foreach (Document::query()->withoutContent()->where('folder_id', $folder->id)->published()->get() as $document) {
            $zip->addDocument($document, $path.'/'.$document->original_name);
        }

        foreach (Folder::where('parent_id', $folder->id)->get() as $child) {
            if ($child->permissions()->exists() && ! ($sharedBy && $child->userHasAccess($sharedBy))) {
                continue;
            }

            $this->addFolderToZip($zip, $child, $path.'/'.$child->name, $sharedBy);
        }
    }

    /**
     * Whether this visitor may see what the link shares. No link opens anonymously:
     * it takes the link's password, or an account that can already open the item.
     * On a private link a password is an extra step on top of the allow-list check
     * in guardPrivate(), not an alternative to it.
     */
    protected function isUnlocked(Request $request, ShareLink $link): bool
    {
        $enteredPassword = $link->hasPassword()
            && $request->session()->get("share_unlocked_{$link->token}") === $link->unlockFingerprint();

        if ($link->isPrivate()) {
            return ! $link->hasPassword() || $enteredPassword;
        }

        return $enteredPassword || (Auth::check() && $link->isAuthorized(Auth::user()));
    }

    /**
     * Private links require the visitor to be signed in and on the link's
     * allow-list. Returns a redirect-to-login response for guests, aborts 403
     * for a signed-in but unauthorized visitor, or null when access is fine.
     */
    protected function guardPrivate(ShareLink $link): mixed
    {
        if (! $link->isPrivate()) {
            return null;
        }

        if (! Auth::check()) {
            return redirect()->guest(route('login'));
        }

        abort_unless($link->isAuthorized(Auth::user()), 403, "You don't have access to this shared link.");

        return null;
    }

    protected function isGone(ShareLink $link): bool
    {
        if ($link->isExpired()) {
            return true;
        }

        if ($link->document) {
            return $link->document->trashed() || ! $link->document->isApproved() || $link->document->isObsolete();
        }

        if ($link->folder) {
            return $link->folder->trashed();
        }

        return true;
    }
}
