<?php

namespace App\Notifications;

use App\Models\Document;
use App\Notifications\Messages\SystemMail;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * One reminder for everything that has waited too long for a person's approval.
 */
class ApprovalReminder extends Notification
{
    protected const FILES_LISTED = 10;

    /**
     * @param  Collection<int, Document>  $documents
     */
    public function __construct(public Collection $documents) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_pending_approval ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): SystemMail
    {
        $mail = (new SystemMail)
            ->subject($this->documents->count() === 1 ? 'Reminder: a file is waiting for your approval' : "Reminder: {$this->documents->count()} files are waiting for your approval")
            ->status('Pending approval', SystemMail::WARNING)
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message());

        if ($this->documents->count() > 1) {
            foreach ($this->documents->take(self::FILES_LISTED) as $document) {
                $mail->line("- {$document->original_name} ({$document->submitter()->name}, {$document->submittedAt()->diffForHumans()})");
            }

            if ($this->documents->count() > self::FILES_LISTED) {
                $mail->line('- and '.($this->documents->count() - self::FILES_LISTED).' more');
            }
        }

        return $mail->action('Review documents', route('drive.approvals'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_ids' => $this->documents->pluck('id')->all(),
            'message' => $this->message(),
            'url' => route('drive.approvals'),
        ];
    }

    protected function message(): string
    {
        if ($this->documents->count() > 1) {
            return "{$this->documents->count()} files are still waiting for your approval.";
        }

        $document = $this->documents->first();

        return "\"{$document->original_name}\" is still waiting for your approval. {$document->submitter()->name} submitted it {$document->submittedAt()->diffForHumans()}.";
    }
}
