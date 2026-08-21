<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentAccess extends Model
{
    public const ACTION_VIEWED = 'viewed';

    public const ACTION_DOWNLOADED = 'downloaded';

    public $timestamps = false;

    protected $fillable = [
        'document_id',
        'document_name',
        'user_id',
        'action',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DocumentAccess $access) {
            $access->created_at ??= now();
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return $this->action === self::ACTION_DOWNLOADED ? 'Downloaded' : 'Viewed';
    }
}
