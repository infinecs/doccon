<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A version of a document other than the current one, whose content is on the document
 * itself: either one the current version replaced, or a newer one that's waiting for
 * approval (or didn't get it).
 */
class DocumentVersion extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Replaced by another version before anyone reviewed it. */
    public const STATUS_WITHDRAWN = 'withdrawn';

    protected $fillable = [
        'document_id',
        'version_number',
        'path',
        'mime_type',
        'size',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'uploaded_by',
        'uploaded_at',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'version_number' => 'integer',
            'reviewed_at' => 'datetime',
            'uploaded_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending approval',
            self::STATUS_APPROVED => 'Superseded',
            self::STATUS_REJECTED => 'Rejected',
            default => 'Not reviewed',
        };
    }
}
