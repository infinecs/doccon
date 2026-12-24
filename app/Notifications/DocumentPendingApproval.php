<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Notifications\Messages\SystemMail;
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

    public function toMail(object $notifiable): SystemMail
    {
        $version = $this->document->pendingVersion ?? $this->document;

        return (new SystemMail)
            ->subject("Approval needed: {$this->document->original_name}")
            ->status('Pending approval', SystemMail::WARNING)
            ->greeting("Hi {$notifiable->name},")
            ->line($this->document->versionAwaitingReview() > 1
                ? 'A new version of a document is waiting for your approval. The current version stays in use until you decide.'
                : 'A new document is waiting for your approval.')
            ->details([
                'Document' => $this->document->original_name,
                'Code' => $this->document->code,
                'Version' => $version->version_label,
                'Type of change' => $version->change_type ? DocumentVersion::changeTypeLabel($version->change_type) : null,
                'Folder' => $this->document->folder?->name,
                'Submitted by' => $this->document->submitter()->name,
                'Submitted on' => $this->document->submittedAt()->format('j M Y'),
            ])
            ->quote('What changed', $version->change_notes)
            ->action('Review document', route('drive.approvals'))
            ->line('You received this because you approve documents in this folder.');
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
