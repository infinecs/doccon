<?php

namespace App\Notifications;

use App\Models\Folder;
use App\Models\FolderPermission;
use App\Notifications\Messages\SystemMail;
use Illuminate\Notifications\Notification;

class FolderAccessGranted extends Notification
{
    public function __construct(public Folder $folder, public FolderPermission $permission) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->notify_email_folder_access_granted ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): SystemMail
    {
        return (new SystemMail)
            ->subject("Folder access: {$this->folder->name}")
            ->status('Access given')
            ->greeting("Hi {$notifiable->name},")
            ->line('You have been given access to a folder.')
            ->details([
                'Folder' => $this->folder->name,
                'Your access' => $this->permission->label(),
            ])
            ->action('Open folder', route('drive.index', ['folder' => $this->folder->id]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'folder_id' => $this->folder->id,
            'folder_name' => $this->folder->name,
            'access' => $this->permission->access,
            'label' => $this->permission->label(),
            'message' => "You were given \"{$this->permission->label()}\" access to \"{$this->folder->name}\".",
            'url' => route('drive.index', ['folder' => $this->folder->id]),
        ];
    }
}
