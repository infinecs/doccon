<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\ContentIndexer;
use Illuminate\Console\Command;

class IndexDocumentContent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:index-document-content {--retry : Also try files again that had no readable text last time}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Read the text of files that are not searchable by their contents yet';

    /**
     * Execute the console command.
     */
    public function handle(ContentIndexer $indexer): int
    {
        $checked = 0;
        $indexed = 0;

        $documents = Document::query()
            ->whereNull('content')
            ->unless($this->option('retry'), fn ($query) => $query->whereNull('content_indexed_at'));

        foreach ($documents->lazyById(50) as $document) {
            $checked++;
            $indexed += $indexer->index($document) ? 1 : 0;
        }

        $this->info("Indexed {$indexed} of {$checked} document(s) that had no searchable content yet.");

        return self::SUCCESS;
    }
}
