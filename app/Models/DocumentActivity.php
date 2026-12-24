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

    public const ACTION_REVIEWED = 'reviewed';

    public const ACTION_DETAILS_CHANGED = 'details_changed';

    public const ACTION_MADE_OBSOLETE = 'made_obsolete';

    public const ACTION_REINSTATED = 'reinstated';

    protected $fillable = [
        'folder_id',
        'document_id',
        'document_name',
        'action',
        'user_id',
        'note',
    ];

    /**
     * @param  string|null  $note  Anything worth keeping about it, like the reason given.
     */
    public static function record(Document $document, string $action, User $user, ?string $note = null): void
    {
        static::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => $action,
            'user_id' => $user->id,
            'note' => $note,
        ]);
    }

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
            self::ACTION_REVIEWED => 'Reviewed, no change needed',
            self::ACTION_DETAILS_CHANGED => 'Code or title changed',
            self::ACTION_MADE_OBSOLETE => 'Made obsolete',
            self::ACTION_REINSTATED => 'Put back in use',
            default => ucfirst($this->action),
        };
    }
}
