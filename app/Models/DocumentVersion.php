<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    public const CHANGE_MINOR = 'minor';

    public const CHANGE_MAJOR = 'major';

    protected $fillable = [
        'document_id',
        'version_number',
        'version_label',
        'change_type',
        'change_notes',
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

    /**
     * The version as people see it, like "1.1". See Document::getVersionLabelAttribute().
     */
    public function getVersionLabelAttribute(?string $value): string
    {
        return $value ?? (string) $this->version_number;
    }

    public static function changeTypeLabel(string $type): string
    {
        return $type === self::CHANGE_MINOR ? 'Minor change' : 'Major change';
    }

    /**
     * The kind of change it is to add this version again: going back to an approved one
     * is major, and resubmitting one that wasn't approved is whatever it was before.
     */
    public function changeTypeWhenAddedAgain(): string
    {
        return $this->isApproved() ? self::CHANGE_MAJOR : ($this->change_type ?? self::CHANGE_MAJOR);
    }

    /**
     * What this version is called when it's opened or downloaded: the document's name, with
     * this version's own type in case it's from before every file had to be a PDF.
     */
    public function fileName(): string
    {
        $name = $this->document->original_name;
        $extension = pathinfo($this->path, PATHINFO_EXTENSION);
        $namedPdf = Str::lower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf';

        return $extension === '' || $this->isPdf() === $namedPdf ? $name : pathinfo($name, PATHINFO_FILENAME).'.'.$extension;
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    public function previewKind(): ?string
    {
        return Document::previewKindOf($this->mime_type, $this->fileName());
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
