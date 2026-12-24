<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentVersion;
use App\Services\ControlledCopies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function __construct(protected ControlledCopies $copies) {}

    public function download(Document $document)
    {
        Gate::authorize('download', $document);

        abort_unless(Storage::disk('local')->exists($document->path), 404);

        DocumentAccess::create([
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'user_id' => Auth::id(),
            'action' => DocumentAccess::ACTION_DOWNLOADED,
        ]);

        return $this->copies->download($document, ControlledCopies::readerName(Auth::user()));
    }

    public function downloadVersion(Document $document, DocumentVersion $version)
    {
        $this->authorizeVersion($document, $version);
        Gate::authorize('download', $document);

        return $this->copies->download($document, ControlledCopies::readerName(Auth::user()), $version);
    }

    public function preview(Document $document)
    {
        Gate::authorize('view', $document);

        abort_unless(in_array($document->previewKind(), ['image', 'pdf', 'text'], true), 404);

        return $this->copies->preview($document, ControlledCopies::readerName(Auth::user()));
    }

    public function previewVersion(Document $document, DocumentVersion $version)
    {
        $this->authorizeVersion($document, $version);

        abort_unless(in_array($version->previewKind(), ['image', 'pdf', 'text'], true), 404);

        return $this->copies->preview($document, ControlledCopies::readerName(Auth::user()), $version);
    }

    protected function authorizeVersion(Document $document, DocumentVersion $version): void
    {
        abort_unless($version->document_id === $document->id, 404);
        Gate::authorize('viewVersion', [$document, $version]);

        $version->setRelation('document', $document);
    }
}
