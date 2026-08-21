<?php

namespace App\Console\Commands;

use App\Models\Document;
use Illuminate\Console\Command;

class IndexDocumentContent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:index-document-content';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill searchable text content for documents uploaded before full-text search was added';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $documents = Document::whereNull('content')->get();
        $indexed = 0;

        foreach ($documents as $document) {
            $content = $document->extractSearchableContent();

            if ($content !== null) {
                $document->update(['content' => $content]);
                $indexed++;
            }
        }

        $this->info("Indexed {$indexed} of {$documents->count()} document(s) that had no searchable content yet.");

        return self::SUCCESS;
    }
}
