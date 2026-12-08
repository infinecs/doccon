<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ShareController extends Controller
{
    public function show(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->with(['document', 'folder.documents'])->firstOrFail();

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

        return view('share.show', ['link' => $link]);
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
        $link = ShareLink::where('token', $token)->with(['document', 'folder'])->firstOrFail();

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

            return Storage::disk('local')->download($document->path, $document->original_name);
        }

        return $this->downloadFolderZip($link->folder, $link->creator);
    }

    protected function downloadFolderZip(Folder $folder, ?User $sharedBy)
    {
        $zipPath = storage_path('app/tmp/'.Str::uuid().'.zip');

        if (! is_dir(dirname($zipPath))) {
            mkdir(dirname($zipPath), 0755, true);
        }

        $zip = new ZipArchive;
        $openResult = $zip->open($zipPath, ZipArchive::CREATE);
        abort_unless($openResult === true, 500, "Could not create zip archive (error code {$openResult}).");

        $this->addFolderToZip($zip, $folder, $folder->name, $sharedBy);

        $zip->close();
        abort_unless(file_exists($zipPath), 500, 'Zip archive was not written.');

        return response()->download($zipPath, $folder->name.'.zip')->deleteFileAfterSend(true);
    }

    /**
     * A subfolder with its own access list is only included if the person who shared
     * the link can open it themselves.
     */
    protected function addFolderToZip(ZipArchive $zip, Folder $folder, string $path, ?User $sharedBy): void
    {
        $zip->addEmptyDir($path);

        $documents = Document::query()->where('folder_id', $folder->id)->where('status', Document::STATUS_APPROVED)->get();

        foreach ($documents as $document) {
            if (Storage::disk('local')->exists($document->path)) {
                $zip->addFile(Storage::disk('local')->path($document->path), $path.'/'.$document->original_name);
            }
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
            return $link->document->trashed() || ! $link->document->isApproved();
        }

        if ($link->folder) {
            return $link->folder->trashed();
        }

        return true;
    }
}
