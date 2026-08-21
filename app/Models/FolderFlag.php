<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderFlag extends Model
{
    protected $fillable = [
        'folder_id',
        'user_id',
        'is_favorite',
        'pinned_at',
    ];

    protected function casts(): array
    {
        return [
            'is_favorite' => 'boolean',
            'pinned_at' => 'datetime',
        ];
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
