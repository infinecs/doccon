<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentFlag extends Model
{
    protected $fillable = [
        'document_id',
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

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
