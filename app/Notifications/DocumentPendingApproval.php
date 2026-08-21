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
        return (new MailMessage)
            ->subject('Document awaiting your approval')
            ->greeting("Hi {$notifiable->name},")
            ->line("{$this->document->user->name} uploaded \"{$this->document->original_name}\" and it's waiting for your approval.")
            ->action('Review it', route('drive.approvals'))
            ->line('You are receiving this because you can approve documents in this folder.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_id' => $this->document->id,
            'document_name' => $this->document->original_name,
            'uploaded_by' => $this->document->user->name,
            'folder_id' => $this->document->folder_id,
            'message' => "{$this->document->user->name} uploaded \"{$this->document->original_name}\" for approval.",
            'url' => route('drive.approvals'),
        ];
    }
}
