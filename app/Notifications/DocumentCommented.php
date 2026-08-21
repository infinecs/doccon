<?php

namespace App\Notifications;

use App\Models\DocumentComment;
use Illuminate\Notifications\Messages\MailMessage;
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

    public function toMail(object $notifiable): MailMessage
    {
        $commenterName = $this->comment->user->name ?? 'Someone';

        return (new MailMessage)
            ->subject('New comment on "'.$this->comment->document->original_name.'"')
            ->greeting("Hi {$notifiable->name},")
            ->line("{$commenterName} commented on \"{$this->comment->document->original_name}\":")
            ->line('"'.$this->comment->body.'"')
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
