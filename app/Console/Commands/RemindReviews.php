<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\User;
use App\Notifications\ReviewReminder;
use App\Services\DocumentRegister;
use App\Services\DocumentVersioning;
use Illuminate\Console\Command;

class RemindReviews extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:remind-reviews';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remind owners and approvers about documents that are due for review';

    /**
     * Execute the console command.
     */
    public function handle(DocumentRegister $register, DocumentVersioning $versioning): int
    {
        $people = collect();
        $files = collect();

        $documents = $register->inUse()
            ->filter(fn (Document $document) => $this->needsReminder($document))
            ->sortBy(fn (Document $document) => $document->reviewDueAt());

        foreach ($documents as $document) {
            $owner = $document->user && ! $document->user->isSuspended() && $document->user->can('view', $document) ? [$document->user] : [];

            foreach ($versioning->approversFor($document, 'completeReview')->merge($owner)->unique('id') as $person) {
                $people[$person->id] = $person;
                $files[$person->id] = ($files[$person->id] ?? collect())->push($document);
            }
        }

        // Recorded first, so a mail server problem can't lead to the same reminder every day.
        Document::whereKey($documents->pluck('id'))->toBase()->update(['review_reminded_at' => now()]);

        $people->each(fn (User $person) => rescue(fn () => $person->notify(new ReviewReminder($files[$person->id]))));

        $this->info("Reminded {$people->count()} person(s) about {$documents->count()} document(s).");

        return self::SUCCESS;
    }

    /**
     * Once when the review comes near, once when it's overdue, and then every 30 days.
     */
    protected function needsReminder(Document $document): bool
    {
        if (! $document->isReviewOverdue() && ! $document->isReviewDueSoon()) {
            return false;
        }

        $due = $document->reviewDueAt();
        $reminded = $document->review_reminded_at;

        return $reminded === null
            || $reminded->lt($due->copy()->subDays(Document::REVIEW_NOTICE_DAYS))
            || ($document->isReviewOverdue() && ($reminded->lt($due->copy()->addDay()) || $reminded->lte(now()->subDays(30))));
    }
}
