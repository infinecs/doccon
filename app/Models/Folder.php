<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'user_id',
        'name',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Folder::class, 'parent_id')->orderBy('name');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(FolderPermission::class);
    }

    public function approvers(): HasMany
    {
        return $this->permissions()->where('access', FolderPermission::ACCESS_APPROVER);
    }

    public function members(): HasMany
    {
        return $this->permissions()->where('access', FolderPermission::ACCESS_MEMBER);
    }

    /**
     * A folder with no explicit permissions configured is open to everyone.
     */
    public function isRestricted(): bool
    {
        return $this->permissions()->exists();
    }

    public function userHasAccess(User $user): bool
    {
        if ($user->isAdmin() || $user->id === $this->user_id) {
            return true;
        }

        if (! $this->isRestricted()) {
            return true;
        }

        return $this->permissions()->where('user_id', $user->id)->exists();
    }

    public function userCanApprove(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($this->approvers()->exists()) {
            return $this->approvers()->where('user_id', $user->id)->exists();
        }

        return $user->canApprove();
    }

    /**
     * Ancestors from root to this folder's direct parent.
     *
     * @return array<int, Folder>
     */
    public function ancestors(): array
    {
        $ancestors = [];
        $folder = $this->parent;

        while ($folder !== null) {
            array_unshift($ancestors, $folder);
            $folder = $folder->parent;
        }

        return $ancestors;
    }
}
