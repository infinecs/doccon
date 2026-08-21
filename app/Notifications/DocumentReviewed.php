<?php

namespace App\Notifications;

use App\Models\Document;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentReviewed extends Notification
{
    public function __construct(public Document $document) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_document_reviewed ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verb = $this->document->isApproved() ? 'approved' : 'rejected';

        $mail = (new MailMessage)
            ->subject("Your document was {$verb}")
            ->greeting("Hi {$notifiable->name},")
            ->line("\"{$this->document->original_name}\" was {$verb}".($this->document->approver ? " by {$this->document->approver->name}" : '').'.');

        if ($this->document->isRejected() && $this->document->rejection_reason) {
            $mail->line("Reason: {$this->document->rejection_reason}");
        }

        return $mail->action('View in Drive', route('drive.index', $this->document->folder_id ? ['folder' => $this->document->folder_id] : []));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $verb = $this->document->isApproved() ? 'approved' : 'rejected';

        return [
            'document_id' => $this->document->id,
            'document_name' => $this->document->original_name,
            'status' => $this->document->status,
            'reviewed_by' => $this->document->approver?->name,
            'rejection_reason' => $this->document->rejection_reason,
            'folder_id' => $this->document->folder_id,
            'message' => "\"{$this->document->original_name}\" was {$verb}".($this->document->approver ? " by {$this->document->approver->name}" : '').'.',
            'url' => route('drive.index', $this->document->folder_id ? ['folder' => $this->document->folder_id] : []),
        ];
    }
}
