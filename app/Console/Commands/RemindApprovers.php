<?php

namespace App\Console\Commands;

use App\Livewire\Drive\Approvals;
use App\Models\Document;
use App\Models\User;
use App\Notifications\ApprovalReminder;
use App\Services\DocumentVersioning;
use Illuminate\Console\Command;

class RemindApprovers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:remind-approvers {--hours='.Approvals::AGING_HOURS.' : Remind about files whose approvers last heard about them this long ago}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remind approvers about files that are still waiting for approval';

    /**
     * Execute the console command.
     */
    public function handle(DocumentVersioning $versioning): int
    {
        $cutoff = now()->subHours((int) $this->option('hours'));
        $people = collect();
        $files = collect();

        $documents = Document::query()
            ->withoutContent()
            ->awaitingReview()
            ->with(['user', 'folder', 'versionUploader', 'pendingVersion.uploadedBy'])
            ->get()
            ->filter(fn (Document $document) => ($document->approvers_notified_at ?? $document->submittedAt())->lte($cutoff))
            ->sortBy(fn (Document $document) => $document->submittedAt());

        foreach ($documents as $document) {
            foreach ($versioning->approversFor($document) as $approver) {
                $people[$approver->id] = $approver;
                $files[$approver->id] = ($files[$approver->id] ?? collect())->push($document);
            }
        }

        // Recorded first, so a mail server problem can't lead to the same reminder every day.
        Document::whereKey($documents->modelKeys())->toBase()->update(['approvers_notified_at' => now()]);

        $people->each(fn (User $person) => rescue(fn () => $person->notify(new ApprovalReminder($files[$person->id]))));

        $this->info("Reminded {$people->count()} approver(s) about {$documents->count()} file(s).");

        return self::SUCCESS;
    }
}
