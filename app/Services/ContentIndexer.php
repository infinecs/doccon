<?php

namespace App\Services;

use App\Models\Document;

/**
 * Keeps the text that Drive's search looks through up to date.
 */
class ContentIndexer
{
    /** Larger PDFs wait for the scheduled app:index-document-content command. */
    protected const MAX_DEFERRED_BYTES = 10 * 1024 * 1024;

    /**
     * Index a file that was just added. Reading a PDF can be slow or run out of memory, so
     * that happens after the response is sent, where it can't make the upload fail.
     */
    public function indexNewFile(Document $document): void
    {
        if ($document->previewKind() !== 'pdf') {
            $this->index($document);
        } elseif ($document->size <= self::MAX_DEFERRED_BYTES) {
            defer(fn () => $this->index($document));
        }
    }

    /**
     * Returns whether any text was found.
     */
    public function index(Document $document): bool
    {
        // Matching on the path as well means a version added meanwhile isn't given this one's text.
        $row = fn () => Document::withTrashed()->whereKey($document->id)->where('path', $document->path)->toBase();

        // Recorded first, so that a file that crashes PHP isn't tried again on every run.
        $row()->update(['content_indexed_at' => now()]);

        $content = $document->extractSearchableContent();

        if ($content === null) {
            return false;
        }

        $row()->update(['content' => $content]);

        return true;
    }
}
