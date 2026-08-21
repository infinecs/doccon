<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\Folder;
use Illuminate\Console\Command;

class PurgeTrash extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:purge-trash {--days=30 : Delete trashed items older than this many days}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Permanently delete folders and documents that have sat in the trash past the retention period';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));

        $documents = Document::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();

        foreach ($documents as $document) {
            $document->purgeStorage();
            $document->forceDelete();
        }

        $folders = Folder::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();

        foreach ($folders as $folder) {
            // Force-deleting a folder cascades at the DB level and would silently strand
            // any document rows still pointing at it, so purge them first.
            Document::withTrashed()->where('folder_id', $folder->id)->get()->each(function (Document $document) {
                $document->purgeStorage();
                $document->forceDelete();
            });

            $folder->forceDelete();
        }

        $this->info("Purged {$documents->count()} document(s) and {$folders->count()} folder(s) from trash.");

        return self::SUCCESS;
    }
}
