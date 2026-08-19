<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderPermission extends Model
{
    public const ACCESS_APPROVER = 'approver';

    public const ACCESS_MEMBER = 'member';

    protected $fillable = [
        'folder_id',
        'user_id',
        'access',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isApprover(): bool
    {
        return $this->access === self::ACCESS_APPROVER;
    }
}
