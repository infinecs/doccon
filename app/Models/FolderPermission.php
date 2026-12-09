<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderPermission extends Model
{
    public const ACCESS_APPROVER = 'approver';

    public const ACCESS_EDITOR = 'editor';

    public const ACCESS_VIEWER = 'viewer';

    protected $fillable = [
        'folder_id',
        'user_id',
        'team_id',
        'access',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Folder::forgetAccessAnswers());
        static::deleted(fn () => Folder::forgetAccessAnswers());
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isApprover(): bool
    {
        return $this->access === self::ACCESS_APPROVER;
    }

    public function isEditor(): bool
    {
        return $this->access === self::ACCESS_EDITOR;
    }

    public function isViewer(): bool
    {
        return $this->access === self::ACCESS_VIEWER;
    }

    public function isTeamGrant(): bool
    {
        return $this->team_id !== null;
    }

    public function subjectName(): string
    {
        return $this->isTeamGrant() ? $this->team->name : $this->user->name;
    }

    public function label(): string
    {
        return match ($this->access) {
            self::ACCESS_APPROVER => 'Approver',
            self::ACCESS_EDITOR => 'Can edit',
            self::ACCESS_VIEWER => 'Can view',
            default => ucfirst($this->access),
        };
    }
}
