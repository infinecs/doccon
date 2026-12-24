<?php

namespace App\Notifications;

use App\Models\Document;
use App\Notifications\Messages\SystemMail;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * One reminder for every document of a person's that's due for its periodic review.
 */
class ReviewReminder extends Notification
{
    protected const FILES_LISTED = 10;

    /**
     * @param  Collection<int, Document>  $documents  The ones due first come first.
     */
    public function __construct(public Collection $documents) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_review_due ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): SystemMail
    {
        $overdue = $this->documents->contains(fn (Document $document) => $document->isReviewOverdue());

        $mail = (new SystemMail)
            ->subject($this->documents->count() === 1 ? 'Document due for review' : "{$this->documents->count()} documents due for review")
            ->status($overdue ? 'Review overdue' : 'Review due', $overdue ? SystemMail::DANGER : SystemMail::WARNING)
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message());

        if ($this->documents->count() > 1) {
            foreach ($this->documents->take(self::FILES_LISTED) as $document) {
                $mail->line("- {$this->describe($document)}");
            }

            if ($this->documents->count() > self::FILES_LISTED) {
                $mail->line('- and '.($this->documents->count() - self::FILES_LISTED).' more');
            }
        }

        return $mail
            ->line('If it needs changes, upload a new version. If it\'s still correct, an approver can mark it as reviewed.')
            ->action('See the documents', $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_ids' => $this->documents->pluck('id')->all(),
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    protected function url(): string
    {
        return route('documents.index', ['show' => 'review']);
    }

    protected function message(): string
    {
        if ($this->documents->count() > 1) {
            return "{$this->documents->count()} documents are due for their review.";
        }

        return "{$this->describe($this->documents->first())}.";
    }

    protected function describe(Document $document): string
    {
        $due = $document->reviewDueAt();

        return trim("{$document->code} \"{$document->displayTitle()}\"").($due->lt(today()) ? ' was due for review on ' : ' is due for review on ').$due->format('j M Y');
    }
}
