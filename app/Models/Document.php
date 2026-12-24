<?php

namespace App\Models;

use App\Services\PdfText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class Document extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Reviews due within this many days are pointed out, and people are emailed about them. */
    public const REVIEW_NOTICE_DAYS = 30;

    public const MIME_DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /**
     * File extensions treated as plain text when the mime type alone isn't a clear
     * "text/*" match (browsers and OSes report these inconsistently).
     */
    protected const TEXT_EXTENSIONS = ['txt', 'log', 'csv', 'md', 'json', 'xml', 'yaml', 'yml'];

    protected $fillable = [
        'folder_id',
        'user_id',
        'original_name',
        'path',
        'mime_type',
        'content',
        'content_indexed_at',
        'content_hash',
        'size',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'approvers_notified_at',
        'deleted_by',
        'current_version',
        'version_uploaded_by',
        'version_uploaded_at',
        'version_label',
        'change_type',
        'change_notes',
        'code',
        'title',
        'last_reviewed_at',
        'last_reviewed_by',
        'review_reminded_at',
        'obsolete_at',
        'obsolete_by',
        'obsolete_reason',
        'replaced_by_id',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'approved_at' => 'datetime',
            'version_uploaded_at' => 'datetime',
            'content_indexed_at' => 'datetime',
            'approvers_notified_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
            'review_reminded_at' => 'datetime',
            'obsolete_at' => 'datetime',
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function obsoletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'obsolete_by');
    }

    /**
     * The document to use instead of this one, now that it's obsolete.
     */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'replaced_by_id');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(DocumentFlag::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class)->oldest();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    /**
     * A new version of this (approved) document that's waiting for approval. There's at
     * most one: submitting another withdraws it.
     */
    public function pendingVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('status', DocumentVersion::STATUS_PENDING);
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->latestOfMany('version_number');
    }

    public function versionUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'version_uploaded_by');
    }

    /**
     * The version submitted since the current one, if any: still pending, or rejected.
     */
    public function newerVersion(): ?DocumentVersion
    {
        $latest = $this->latestVersion;

        return $latest && $latest->version_number > $this->current_version ? $latest : null;
    }

    public function nextVersionNumber(): int
    {
        return max($this->current_version, (int) $this->versions()->max('version_number')) + 1;
    }

    /**
     * The current version as people see it, like "1.1". Documents from before minor
     * versions existed have none stored, so their number is used.
     */
    public function getVersionLabelAttribute(?string $value): string
    {
        return $value ?? (string) ($this->current_version ?? 1);
    }

    /**
     * What the next version will be called: from 1, a minor change gives 1.1 and a major
     * one gives 2. Labels already in the history, even rejected ones, aren't used again.
     */
    public function nextVersionLabel(string $changeType): string
    {
        $parse = fn (string $label) => array_map('intval', explode('.', $label.'.0'));
        $used = $this->versions()->get()->pluck('version_label')->push($this->version_label)->map($parse);

        if ($changeType === DocumentVersion::CHANGE_MAJOR) {
            return (string) ($used->max(fn (array $label) => $label[0]) + 1);
        }

        $major = $parse($this->version_label)[0];

        return $major.'.'.($used->filter(fn (array $label) => $label[0] === $major)->max(fn (array $label) => $label[1]) + 1);
    }

    /**
     * Documents with something to review: never approved, or with a new version waiting.
     */
    public function scopeAwaitingReview(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('status', self::STATUS_PENDING)->orWhereHas('pendingVersion'));
    }

    /**
     * The number of the version a reviewer would be deciding on, or null if there's none.
     */
    public function versionAwaitingReview(): ?int
    {
        return $this->pendingVersion?->version_number ?? ($this->isPending() ? $this->current_version : null);
    }

    public function versionLabelAwaitingReview(): ?string
    {
        return $this->pendingVersion?->version_label ?? ($this->isPending() ? $this->version_label : null);
    }

    /**
     * Who submitted the content that's up for review (or the current content if none is).
     */
    public function submitter(): User
    {
        return ($this->pendingVersion ? $this->pendingVersion->uploadedBy : $this->versionUploader) ?? $this->user;
    }

    public function submittedAt(): Carbon
    {
        return ($this->pendingVersion ? $this->pendingVersion->uploaded_at : $this->version_uploaded_at) ?? $this->created_at;
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withTimestamps();
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class)->latest();
    }

    public function readRequests(): HasMany
    {
        return $this->hasMany(DocumentReadRequest::class);
    }

    public function readConfirmations(): HasMany
    {
        return $this->hasMany(DocumentReadConfirmation::class);
    }

    /**
     * Everyone asked to confirm they've read this, directly or through a team. The owner
     * and suspended accounts never have to.
     *
     * @return Collection<int, User>
     */
    public function requiredReaders(): Collection
    {
        return $this->readRequests()->with(['user', 'team.members'])->get()
            ->flatMap(fn (DocumentReadRequest $request) => $request->team ? $request->team->members : [$request->user])
            ->filter(fn (?User $user) => $user && ! $user->isSuspended() && $user->id !== $this->user_id)
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->toBase();
    }

    /**
     * The required readers who can open the current version and haven't confirmed it yet.
     *
     * @return Collection<int, User>
     */
    public function readersWaiting(): Collection
    {
        $confirmed = $this->readConfirmations()->where('version_number', $this->current_version)->pluck('user_id');

        return $this->requiredReaders()
            ->reject(fn (User $user) => $confirmed->contains($user->id))
            ->filter(fn (User $user) => $user->can('view', $this))
            ->values();
    }

    /**
     * Approved documents whose current version this person was asked to read and hasn't confirmed.
     */
    public function scopeAwaitingReadingBy(Builder $query, User $user): void
    {
        $teamIds = $user->teams()->pluck('teams.id');

        $query->published()
            ->where('documents.user_id', '!=', $user->id)
            ->whereHas('readRequests', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('user_id', $user->id)->orWhereIn('team_id', $teamIds)
            ))
            ->whereDoesntHave('readConfirmations', fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->whereColumn('version_number', 'documents.current_version'));
    }

    /**
     * Everything except documents that were retired.
     */
    public function scopeNotObsolete(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('obsolete_at'));
    }

    /**
     * Approved and not retired: the documents people should be using.
     */
    public function scopePublished(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), self::STATUS_APPROVED)->notObsolete();
    }

    /**
     * Match on the file name, title or document code.
     */
    public function scopeNamedLike(Builder $query, string $term): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('original_name', 'like', "%{$term}%")
            ->orWhere('title', 'like', "%{$term}%")
            ->orWhere('code', 'like', "%{$term}%"));
    }

    public function isObsolete(): bool
    {
        return $this->obsolete_at !== null;
    }

    /**
     * The title typed in for this document, or its file name if there's none.
     */
    public function displayTitle(): string
    {
        return $this->title ?? pathinfo($this->original_name, PATHINFO_FILENAME);
    }

    /**
     * Who approved the current version. A super admin's own uploads need nobody else.
     */
    public function approvedByName(): ?string
    {
        $uploader = $this->versionUploader ?? $this->user;

        return $this->approver?->name ?? ($this->isApproved() && $uploader?->isSuperAdmin() ? $uploader->name : null);
    }

    /**
     * When this document has to be looked at again: the folder's review period after it was
     * approved or last reviewed, whichever is later. Null if it doesn't need reviewing.
     */
    public function reviewDueAt(): ?Carbon
    {
        $months = $this->isApproved() && ! $this->isObsolete() ? $this->folder?->reviewMonths() : null;

        if ($months === null) {
            return null;
        }

        $since = $this->last_reviewed_at?->gt($this->inUseSince()) ? $this->last_reviewed_at->copy() : $this->inUseSince();

        return $since->addMonthsNoOverflow($months)->startOfDay();
    }

    public function isReviewOverdue(): bool
    {
        return (bool) $this->reviewDueAt()?->lt(today());
    }

    /**
     * Due within the notice period, but not overdue.
     */
    public function isReviewDueSoon(): bool
    {
        return (bool) $this->reviewDueAt()?->betweenIncluded(today(), today()->addDays(self::REVIEW_NOTICE_DAYS));
    }

    /**
     * When people could first open the current version.
     */
    public function inUseSince(): Carbon
    {
        return ($this->approved_at ?? $this->version_uploaded_at ?? $this->created_at)->copy();
    }

    public function accesses(): HasMany
    {
        return $this->hasMany(DocumentAccess::class)->latest();
    }

    /**
     * Leave out the extracted text, which can be 200 KB per document, for lists that don't use it.
     */
    public function scopeWithoutContent(Builder $query): void
    {
        $columns = ['id', ...array_diff($this->fillable, ['content']), 'created_at', 'updated_at', 'deleted_at'];

        $query->select($query->qualifyColumns($columns));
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

    /**
     * Which kind of inline preview this document supports: 'image', 'pdf', and 'text'
     * stream straight to the browser; 'docx' is rendered from server-extracted text
     * since browsers have no native Word viewer. Null means no preview is available.
     */
    public function previewKind(): ?string
    {
        return self::previewKindOf($this->mime_type, $this->original_name);
    }

    public static function previewKindOf(?string $mime, string $name): ?string
    {
        $mime ??= '';
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            $mime === 'application/pdf' => 'pdf',
            $mime === self::MIME_DOCX, $extension === 'docx' => 'docx',
            str_starts_with($mime, 'text/'), in_array($extension, self::TEXT_EXTENSIONS, true) => 'text',
            default => null,
        };
    }

    public function isPreviewable(): bool
    {
        return $this->previewKind() !== null;
    }

    /**
     * Server-extracted plain text for kinds the browser can't render directly.
     * Formatting is not preserved for docx — this is a text-only extraction.
     *
     * @param  DocumentVersion|null  $version  Another version, instead of the current one.
     */
    public function previewText(?DocumentVersion $version = null): ?string
    {
        $file = $version ?? $this;

        return match ($file->previewKind()) {
            'text' => $this->readTextPreview($file->path),
            'docx' => $this->extractDocxText($file->path),
            default => null,
        };
    }

    /**
     * Plain text for searching inside files. Null for images, scanned PDFs and other types.
     * A PDF can take a while, so go through ContentIndexer rather than calling this directly.
     */
    public function extractSearchableContent(): ?string
    {
        return match ($this->previewKind()) {
            'text', 'docx' => $this->previewText(),
            'pdf' => Storage::disk('local')->exists($this->path)
                ? app(PdfText::class)->extract(Storage::disk('local')->path($this->path))
                : null,
            default => null,
        };
    }

    protected function readTextPreview(string $path): ?string
    {
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        return Str::limit(Storage::disk('local')->get($path), 200000, "\n\n… (truncated — download the file to see the rest)");
    }

    protected function extractDocxText(string $path): ?string
    {
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        $zip = new ZipArchive;

        if ($zip->open(Storage::disk('local')->path($path)) !== true) {
            return null;
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            return null;
        }

        $xml = str_replace(['</w:p>', '<w:br/>', '<w:tab/>'], ["</w:p>\n", "\n", "\t"], $xml);
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1);

        return Str::limit(trim($text), 200000, "\n\n… (truncated — download the file to see the rest)");
    }

    /**
     * Remove this document's current file and every archived version's file from disk.
     * Call before forceDelete() — the version rows cascade-delete at the DB level, but
     * that cascade doesn't touch storage, so their files must be cleaned up here first.
     */
    public function purgeStorage(): void
    {
        Storage::disk('local')->delete([$this->path, ...$this->versions()->pluck('path')]);
    }
}
