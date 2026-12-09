<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentActivity extends Model
{
    public const ACTION_UPLOADED = 'uploaded';

    public const ACTION_DELETED = 'deleted';

    public const ACTION_RESTORED = 'restored';

    public const ACTION_VERSIONED = 'versioned';

    public const ACTION_VERSION_RESTORED = 'version_restored';

    public const ACTION_RESUBMITTED = 'resubmitted';

    public const ACTION_READ_REQUESTED = 'read_requested';

    public const ACTION_READ_CONFIRMED = 'read_confirmed';

    protected $fillable = [
        'folder_id',
        'document_id',
        'document_name',
        'action',
        'user_id',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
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
        return match ($this->action) {
            self::ACTION_UPLOADED => 'Uploaded',
            self::ACTION_DELETED => 'Deleted',
            self::ACTION_RESTORED => 'Restored',
            self::ACTION_VERSIONED => 'New version uploaded',
            self::ACTION_VERSION_RESTORED => 'Older version brought back',
            self::ACTION_RESUBMITTED => 'Resubmitted for review',
            self::ACTION_READ_REQUESTED => 'Asked to be read',
            self::ACTION_READ_CONFIRMED => 'Confirmed as read',
            default => ucfirst($this->action),
        };
    }
}
