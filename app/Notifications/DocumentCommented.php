<?php

namespace App\Notifications;

use App\Models\DocumentComment;
use App\Notifications\Messages\SystemMail;
use Illuminate\Notifications\Notification;

class DocumentCommented extends Notification
{
    public function __construct(public DocumentComment $comment) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_document_commented ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): SystemMail
    {
        $commenterName = $this->comment->user->name ?? 'Someone';

        return (new SystemMail)
            ->subject("New comment: {$this->comment->document->original_name}")
            ->status('New comment')
            ->greeting("Hi {$notifiable->name},")
            ->line("{$commenterName} commented on your document.")
            ->details([
                'Document' => $this->comment->document->original_name,
                'Code' => $this->comment->document->code,
                'Folder' => $this->comment->document->folder?->name,
            ])
            ->quote("{$commenterName} wrote", $this->comment->body)
            ->action('View document', route('drive.index', $this->comment->document->folder_id ? ['folder' => $this->comment->document->folder_id] : []));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $commenterName = $this->comment->user->name ?? 'Someone';

        return [
            'document_id' => $this->comment->document_id,
            'document_name' => $this->comment->document->original_name,
            'comment_id' => $this->comment->id,
            'commented_by' => $commenterName,
            'message' => "{$commenterName} commented on \"{$this->comment->document->original_name}\".",
            'url' => route('drive.index', $this->comment->document->folder_id ? ['folder' => $this->comment->document->folder_id] : []),
        ];
    }
}
