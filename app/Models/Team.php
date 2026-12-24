<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'created_by',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->orderBy('name');
    }

    /**
     * The top-level folders that belong to this team.
     */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    public function folderPermissions(): HasMany
    {
        return $this->hasMany(FolderPermission::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->created_by !== null && $this->created_by === $user->id;
    }
}
