<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentReview extends Model
{
    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'document_id',
        'document_name',
        'version_number',
        'version_label',
        'folder_id',
        'uploaded_by',
        'decision',
        'reason',
        'reviewer_id',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function getVersionLabelAttribute(?string $value): ?string
    {
        return $value ?? ($this->version_number === null ? null : (string) $this->version_number);
    }

    /**
     * The document's name, saying which version was reviewed if it wasn't the first.
     */
    public function subject(): string
    {
        return $this->version_number > 1
            ? "Version {$this->version_label} of \"{$this->document_name}\""
            : "\"{$this->document_name}\"";
    }

    public function isApproved(): bool
    {
        return $this->decision === self::DECISION_APPROVED;
    }
}
