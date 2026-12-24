<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Folder extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'parent_id',
        'team_id',
        'user_id',
        'name',
        'color',
        'review_months',
        'deleted_by',
    ];

    /**
     * Answers about who can access this folder, kept because a page asks the same ones for
     * every file it lists. They're dropped whenever any access list changes.
     *
     * @var array<string, mixed>
     */
    protected array $accessAnswers = [];

    protected int $accessAnswersFrom = 0;

    protected static int $accessChanges = 0;

    protected function casts(): array
    {
        return ['review_months' => 'integer'];
    }

    protected static function booted(): void
    {
        // Moving a folder or giving it a new owner changes who can open it.
        static::saved(function (Folder $folder) {
            if ($folder->wasChanged('parent_id')) {
                $folder->unsetRelation('parent');
            }

            static::forgetAccessAnswers();
        });
        static::deleted(fn () => static::forgetAccessAnswers());
    }

    public static function forgetAccessAnswers(): void
    {
        static::$accessChanges++;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $answer
     * @return T
     */
    protected function rememberAccess(string $question, callable $answer): mixed
    {
        if ($this->accessAnswersFrom !== static::$accessChanges) {
            $this->accessAnswers = [];
            $this->accessAnswersFrom = static::$accessChanges;
        }

        if (! array_key_exists($question, $this->accessAnswers)) {
            $this->accessAnswers[$question] = $answer();
        }

        return $this->accessAnswers[$question];
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Folder::class, 'parent_id')->orderBy('name');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class)->latest();
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(FolderPermission::class);
    }

    public function flags(): HasMany
    {
        return $this->hasMany(FolderFlag::class);
    }

    public function approvers(): HasMany
    {
        return $this->permissions()->where('access', FolderPermission::ACCESS_APPROVER);
    }

    public function editors(): HasMany
    {
        return $this->permissions()->where('access', FolderPermission::ACCESS_EDITOR);
    }

    public function viewers(): HasMany
    {
        return $this->permissions()->where('access', FolderPermission::ACCESS_VIEWER);
    }

    /**
     * The folder that says which team this one belongs to: itself or the nearest parent
     * that has a team. Null means no team, where only admins can add things.
     */
    public function teamFolder(): ?Folder
    {
        return $this->rememberAccess('team-folder', fn () => $this->team_id !== null ? $this : $this->parent?->teamFolder());
    }

    public function isInTeamOf(User $user): bool
    {
        $folder = $this->teamFolder();

        return $folder !== null
            && $folder->rememberAccess("member-{$user->id}", fn () => $user->teams()->whereKey($folder->team_id)->exists());
    }

    /**
     * Top-level folders nobody has chosen a team for, where only admins can add files.
     */
    public function scopeWithoutTeam(Builder $query): void
    {
        $query->whereNull('parent_id')->whereNull('team_id');
    }

    /**
     * How often documents here have to be reviewed, in months: this folder's own setting or
     * the nearest parent's. Null means they don't have review dates.
     */
    public function reviewMonths(): ?int
    {
        return $this->rememberAccess('review-months', fn () => $this->review_months !== null
            ? ($this->review_months ?: null)
            : $this->parent?->reviewMonths());
    }

    /**
     * Put this folder somewhere else. Inside another folder it follows that one's team; at
     * the top level it keeps the team it had.
     */
    public function moveTo(?int $parentId): void
    {
        $this->update([
            'team_id' => $parentId === null ? $this->teamFolder()?->team_id : null,
            'parent_id' => $parentId,
        ]);
    }

    /**
     * The folder whose access list applies here: this folder if it has its own list,
     * otherwise the nearest ancestor that has one. Null means open to everyone.
     */
    public function accessSource(): ?Folder
    {
        return $this->rememberAccess('source', fn () => $this->permissions()->exists() ? $this : $this->parent?->accessSource());
    }

    /**
     * Restricted either by its own access list or by one inherited from a parent folder.
     */
    public function isRestricted(): bool
    {
        return $this->accessSource() !== null;
    }

    /**
     * Whether the user owns this folder, or a parent folder whose access list it follows.
     */
    protected function isOwnedWithinAccessSource(User $user, Folder $source): bool
    {
        $folder = $this;

        while ($folder !== null) {
            if ($folder->user_id === $user->id) {
                return true;
            }

            $folder = $folder->is($source) ? null : $folder->parent;
        }

        return false;
    }

    /**
     * The highest access level this user holds on the folder, from either a direct
     * grant or a grant to any team they belong to, on whichever access list applies
     * here (see accessSource). Null if they have no grant at all.
     */
    public function effectiveAccessLevel(User $user): ?string
    {
        $source = $this->accessSource();

        return $source?->rememberAccess("level-{$user->id}", fn () => $source->grantedAccessLevel($user));
    }

    /**
     * The highest access level this folder's own access list gives the user.
     */
    protected function grantedAccessLevel(User $user): ?string
    {
        $teamIds = $user->teams()->pluck('teams.id');

        $levels = $this->permissions()
            ->where(function ($query) use ($user, $teamIds) {
                $query->where('user_id', $user->id);

                if ($teamIds->isNotEmpty()) {
                    $query->orWhereIn('team_id', $teamIds);
                }
            })
            ->pluck('access');

        if ($levels->isEmpty()) {
            return null;
        }

        return match (true) {
            $levels->contains(FolderPermission::ACCESS_APPROVER) => FolderPermission::ACCESS_APPROVER,
            $levels->contains(FolderPermission::ACCESS_EDITOR) => FolderPermission::ACCESS_EDITOR,
            default => FolderPermission::ACCESS_VIEWER,
        };
    }

    public function userHasAccess(User $user): bool
    {
        if ($user->isAdmin() || $user->id === $this->user_id) {
            return true;
        }

        $source = $this->accessSource();

        if ($source === null || $this->isOwnedWithinAccessSource($user, $source)) {
            return true;
        }

        return $this->effectiveAccessLevel($user) !== null;
    }

    /**
     * Whether the user can create subfolders and upload files into this folder. That takes
     * being in its team; an access list can only narrow it down further.
     */
    public function userCanEdit(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $this->isInTeamOf($user)) {
            return false;
        }

        if ($user->id === $this->user_id) {
            return true;
        }

        $source = $this->accessSource();

        if ($source === null || $this->isOwnedWithinAccessSource($user, $source)) {
            return true;
        }

        return in_array(
            $this->effectiveAccessLevel($user),
            [FolderPermission::ACCESS_EDITOR, FolderPermission::ACCESS_APPROVER],
            true
        );
    }

    /**
     * Whether the user can take copies out of this folder. Everyone else who can open it
     * only gets the preview.
     */
    public function userCanDownload(User $user): bool
    {
        return ($this->userHasAccess($user) && ($user->isAdmin() || $this->isInTeamOf($user)))
            || $this->userCanApprove($user);
    }

    public function userCanApprove(User $user): bool
    {
        return $this->rememberAccess("approve-{$user->id}", fn () => $this->determineCanApprove($user));
    }

    protected function determineCanApprove(User $user): bool
    {
        if ($this->userCanApproveDirectly($user)) {
            return true;
        }

        // Honor one level of approval delegation: if someone who could approve
        // this folder has temporarily handed that authority to $user, treat
        // $user as eligible too.
        return $user->activeDelegators()->contains(fn (User $delegator) => $this->userCanApproveDirectly($delegator));
    }

    protected function userCanApproveDirectly(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isApprover() || ! $this->isInTeamOf($user) || ! $this->userHasAccess($user)) {
            return false;
        }

        return ! $this->accessSource()?->approvers()->exists()
            || $this->effectiveAccessLevel($user) === FolderPermission::ACCESS_APPROVER;
    }

    /**
     * Ancestors from root to this folder's direct parent.
     *
     * @return array<int, Folder>
     */
    public function ancestors(): array
    {
        $ancestors = [];
        $folder = $this->parent;

        while ($folder !== null) {
            array_unshift($ancestors, $folder);
            $folder = $folder->parent;
        }

        return $ancestors;
    }

    /**
     * All descendant folder IDs (children, grandchildren, ...), not including this folder.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $queue = [$this->id];

        while ($queue !== []) {
            $children = static::query()->where('parent_id', array_shift($queue))->pluck('id')->all();
            $ids = [...$ids, ...$children];
            $queue = [...$queue, ...$children];
        }

        return $ids;
    }
}
