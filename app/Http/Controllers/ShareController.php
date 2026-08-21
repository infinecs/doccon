<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Folder;
use App\Models\ShareLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        if ($link->hasPassword() && ! $request->session()->get("share_unlocked_{$token}")) {
            return view('share.password', ['token' => $token]);
        }

        return view('share.show', ['link' => $link]);
    }

    public function unlock(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');

        $request->validate(['password' => ['required', 'string']]);

        if (! $link->verifyPassword($request->string('password'))) {
            throw ValidationException::withMessages(['password' => 'Incorrect password.']);
        }

        $request->session()->put("share_unlocked_{$token}", true);

        return redirect()->route('share.show', $token);
    }

    public function download(Request $request, string $token)
    {
        $link = ShareLink::where('token', $token)->with(['document', 'folder'])->firstOrFail();

        abort_if($this->isGone($link), 410, 'This link has expired or is no longer available.');

        if ($redirect = $this->guardPrivate($link)) {
            return $redirect;
        }

        if ($link->hasPassword() && ! $request->session()->get("share_unlocked_{$token}")) {
            abort(403);
        }

        $link->recordAccess();

        if ($link->document) {
            $document = $link->document;
            abort_unless(Storage::disk('local')->exists($document->path), 404);

            return Storage::disk('local')->download($document->path, $document->original_name);
        }

        return $this->downloadFolderZip($link->folder);
    }

    protected function downloadFolderZip(Folder $folder)
    {
        $zipPath = storage_path('app/tmp/'.Str::uuid().'.zip');

        if (! is_dir(dirname($zipPath))) {
            mkdir(dirname($zipPath), 0755, true);
        }

        $zip = new ZipArchive;
        $openResult = $zip->open($zipPath, ZipArchive::CREATE);
        abort_unless($openResult === true, 500, "Could not create zip archive (error code {$openResult}).");

        $this->addFolderToZip($zip, $folder, $folder->name);

        $zip->close();
        abort_unless(file_exists($zipPath), 500, 'Zip archive was not written.');

        return response()->download($zipPath, $folder->name.'.zip')->deleteFileAfterSend(true);
    }

    protected function addFolderToZip(ZipArchive $zip, Folder $folder, string $path): void
    {
        $zip->addEmptyDir($path);

        $documents = Document::query()->where('folder_id', $folder->id)->where('status', Document::STATUS_APPROVED)->get();

        foreach ($documents as $document) {
            if (Storage::disk('local')->exists($document->path)) {
                $zip->addFile(Storage::disk('local')->path($document->path), $path.'/'.$document->original_name);
            }
        }

        foreach (Folder::where('parent_id', $folder->id)->get() as $child) {
            $this->addFolderToZip($zip, $child, $path.'/'.$child->name);
        }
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
