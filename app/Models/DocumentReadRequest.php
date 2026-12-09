<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Asks a person, or everyone in a team, to confirm they've read a document. It stays in
 * force, so each new version has to be confirmed too, and so do people who join the team.
 */
class DocumentReadRequest extends Model
{
    protected $fillable = [
        'document_id',
        'user_id',
        'team_id',
        'requested_by',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
