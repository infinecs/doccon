<?php

namespace App\Notifications;

use App\Models\Document;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentPendingApproval extends Notification
{
    public function __construct(public Document $document) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_pending_approval ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $notes = ($this->document->pendingVersion ?? $this->document)->change_notes;

        return (new MailMessage)
            ->subject('Document awaiting your approval')
            ->greeting("Hi {$notifiable->name},")
            ->line("{$this->document->submitter()->name} uploaded {$this->subject()} and it's waiting for your approval.")
            ->when($notes, fn (MailMessage $mail) => $mail->line("What changed: {$notes}"))
            ->action('Review it', route('drive.approvals'))
            ->line('You are receiving this because you can approve documents in this folder.');
    }

    protected function subject(): string
    {
        return $this->document->versionAwaitingReview() > 1
            ? "version {$this->document->versionLabelAwaitingReview()} of \"{$this->document->original_name}\""
            : "\"{$this->document->original_name}\"";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_id' => $this->document->id,
            'document_name' => $this->document->original_name,
            'uploaded_by' => $this->document->submitter()->name,
            'folder_id' => $this->document->folder_id,
            'message' => "{$this->document->submitter()->name} uploaded {$this->subject()} for approval.",
            'url' => route('drive.approvals'),
        ];
    }
}
