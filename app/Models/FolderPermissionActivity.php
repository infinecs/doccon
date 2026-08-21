<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderPermissionActivity extends Model
{
    public const ACTION_GRANTED = 'granted';

    public const ACTION_CHANGED = 'changed';

    public const ACTION_REVOKED = 'revoked';

    protected $fillable = [
        'folder_id',
        'subject_type',
        'subject_name',
        'access',
        'action',
        'actor_id',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function accessLabel(): string
    {
        return match ($this->access) {
            FolderPermission::ACCESS_APPROVER => 'Approver',
            FolderPermission::ACCESS_EDITOR => 'Can edit',
            FolderPermission::ACCESS_VIEWER => 'Can view',
            default => ucfirst($this->access),
        };
    }

    public function summary(): string
    {
        $actor = $this->actor->name ?? 'Someone';

        return match ($this->action) {
            self::ACTION_GRANTED => "{$actor} gave {$this->subject_name} \"{$this->accessLabel()}\" access.",
            self::ACTION_CHANGED => "{$actor} changed {$this->subject_name}'s access to \"{$this->accessLabel()}\".",
            self::ACTION_REVOKED => "{$actor} removed {$this->subject_name}'s access.",
            default => "{$actor} updated {$this->subject_name}'s access.",
        };
    }
}
