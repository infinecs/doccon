<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\DocumentReview;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentReviewed extends Notification
{
    /**
     * Pass the review when it may have been about a new version, whose outcome isn't
     * always the document's own status. Without one, the document's status is used.
     */
    public function __construct(public Document $document, public ?DocumentReview $review = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_document_reviewed ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Your document was {$this->verb()}")
            ->greeting("Hi {$notifiable->name},")
            ->line($this->summary());

        if ($this->reason()) {
            $mail->line("Reason: {$this->reason()}");
        }

        return $mail->action('View in Drive', $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_id' => $this->document->id,
            'document_name' => $this->document->original_name,
            'status' => $this->verb(),
            'reviewed_by' => $this->reviewer()?->name,
            'rejection_reason' => $this->reason(),
            'folder_id' => $this->document->folder_id,
            'message' => $this->summary(),
            'url' => $this->url(),
        ];
    }

    protected function approved(): bool
    {
        return $this->review ? $this->review->isApproved() : $this->document->isApproved();
    }

    protected function verb(): string
    {
        return $this->approved() ? 'approved' : 'rejected';
    }

    protected function reviewer(): ?User
    {
        return $this->review ? $this->review->reviewer : $this->document->approver;
    }

    protected function reason(): ?string
    {
        if ($this->approved()) {
            return null;
        }

        return $this->review ? $this->review->reason : $this->document->rejection_reason;
    }

    protected function summary(): string
    {
        $subject = $this->review?->subject() ?? "\"{$this->document->original_name}\"";
        $summary = "{$subject} was {$this->verb()}".($this->reviewer() ? " by {$this->reviewer()->name}" : '').'.';

        if (! $this->approved() && $this->document->isApproved()) {
            $summary .= " Version {$this->document->current_version} is still in use.";
        }

        return $summary;
    }

    protected function url(): string
    {
        return route('drive.index', $this->document->folder_id ? ['folder' => $this->document->folder_id] : []);
    }
}
