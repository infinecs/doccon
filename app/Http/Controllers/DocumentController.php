<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function download(Document $document)
    {
        Gate::authorize('view', $document);

        abort_unless(Storage::disk('local')->exists($document->path), 404);

        DocumentAccess::create([
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'user_id' => Auth::id(),
            'action' => DocumentAccess::ACTION_DOWNLOADED,
        ]);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function downloadVersion(Document $document, DocumentVersion $version)
    {
        abort_unless($version->document_id === $document->id, 404);
        Gate::authorize('viewVersion', [$document, $version]);

        abort_unless(Storage::disk('local')->exists($version->path), 404);

        return Storage::disk('local')->download($version->path, $document->original_name);
    }

    public function preview(Document $document)
    {
        Gate::authorize('view', $document);

        abort_unless(in_array($document->previewKind(), ['image', 'pdf', 'text'], true), 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    public function previewVersion(Document $document, DocumentVersion $version)
    {
        abort_unless($version->document_id === $document->id, 404);
        Gate::authorize('viewVersion', [$document, $version]);

        abort_unless(in_array($document->previewKind(), ['image', 'pdf', 'text'], true), 404);
        abort_unless(Storage::disk('local')->exists($version->path), 404);

        return Storage::disk('local')->response($version->path, $document->original_name);
    }
}
