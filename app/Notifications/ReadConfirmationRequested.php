<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\User;
use App\Notifications\Messages\SystemMail;
use Illuminate\Notifications\Notification;

class ReadConfirmationRequested extends Notification
{
    public const REASON_REQUEST = 'request';

    public const REASON_NEW_VERSION = 'new_version';

    public const REASON_REMINDER = 'reminder';

    public function __construct(public Document $document, public string $reason, public ?User $requester = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_read_request ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): SystemMail
    {
        return (new SystemMail)
            ->subject(($this->reason === self::REASON_REMINDER ? 'Reminder to read: ' : 'Please read: ').$this->document->original_name)
            ->status('Reading required', SystemMail::WARNING)
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message())
            ->details([
                'Document' => $this->document->original_name,
                'Code' => $this->document->code,
                'Version' => $this->document->version_label,
                'Folder' => $this->document->folder?->name,
            ])
            ->line('Open the file, read it, then choose "I have read this".')
            ->action('Open document', $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'document_id' => $this->document->id,
            'document_name' => $this->document->original_name,
            'version_number' => $this->document->current_version,
            'folder_id' => $this->document->folder_id,
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    protected function message(): string
    {
        $name = "\"{$this->document->original_name}\"";

        return match ($this->reason) {
            self::REASON_NEW_VERSION => "{$name} has a new version. Please read it and confirm again.",
            self::REASON_REMINDER => "Reminder: please read {$name} and confirm it.",
            default => ($this->requester->name ?? 'Someone')." asked you to read {$name} and confirm it.",
        };
    }

    protected function url(): string
    {
        return route('drive.index', $this->document->folder_id ? ['folder' => $this->document->folder_id] : []);
    }
}
