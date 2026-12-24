<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\DocumentReview;
use App\Models\User;
use App\Notifications\Messages\SystemMail;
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

    public function toMail(object $notifiable): SystemMail
    {
        return (new SystemMail)
            ->subject(ucfirst($this->verb()).": {$this->document->original_name}")
            ->status(ucfirst($this->verb()), $this->approved() ? SystemMail::SUCCESS : SystemMail::DANGER)
            ->greeting("Hi {$notifiable->name},")
            ->line($this->summary())
            ->details([
                'Document' => $this->document->original_name,
                'Code' => $this->document->code,
                'Version' => $this->review->version_label ?? $this->document->version_label,
                'Folder' => $this->document->folder?->name,
                ucfirst($this->verb()).' by' => $this->reviewer()?->name,
            ])
            ->quote('Reason', $this->reason())
            ->action('View in Drive', $this->url());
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
            $summary .= " Version {$this->document->version_label} is still in use.";
        }

        return $summary;
    }

    protected function url(): string
    {
        return route('drive.index', $this->document->folder_id ? ['folder' => $this->document->folder_id] : []);
    }
}
