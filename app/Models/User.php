<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use LogicException;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    /** Approves files for the teams they belong to. */
    public const ROLE_APPROVER = 'approver';

    public const ROLE_USER = 'user';

    /**
     * Ordered from lowest to highest privilege.
     *
     * @var array<int, string>
     */
    public const ROLES = [
        self::ROLE_USER,
        self::ROLE_APPROVER,
        self::ROLE_ADMIN,
        self::ROLE_SUPERADMIN,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'avatar',
        'job_title',
        'department',
        'phone',
        'notify_email_pending_approval',
        'notify_email_document_reviewed',
        'notify_email_folder_access_granted',
        'notify_email_document_commented',
        'notify_email_read_request',
        'notify_email_review_due',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'notify_email_pending_approval' => 'boolean',
            'notify_email_document_reviewed' => 'boolean',
            'notify_email_folder_access_granted' => 'boolean',
            'notify_email_document_commented' => 'boolean',
            'notify_email_read_request' => 'boolean',
            'notify_email_review_due' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_prompted_at' => 'datetime',
            'suspended_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * The database cascades a user's deletion to every folder and document they own
     * (and to other people's documents inside those folders), so hand them over first.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if (! $user->ownsFiles()) {
                return;
            }

            $successor = $user->fileSuccessor()
                ?? throw new LogicException("Cannot delete user {$user->id}: there is no administrator to take over their files.");

            // toBase() keeps updated_at as it was: the files themselves haven't changed.
            Folder::withTrashed()->where('user_id', $user->id)->toBase()->update(['user_id' => $successor->id]);
            Document::withTrashed()->where('user_id', $user->id)->toBase()->update(['user_id' => $successor->id]);
        });
    }

    public function ownsFiles(): bool
    {
        return Folder::withTrashed()->where('user_id', $this->id)->exists()
            || Document::withTrashed()->where('user_id', $this->id)->exists();
    }

    /**
     * Who takes over this user's folders and documents when the account is deleted:
     * the admin doing the deleting, otherwise the longest-standing active super admin,
     * otherwise an admin.
     */
    public function fileSuccessor(): ?User
    {
        $actor = Auth::user();

        if ($actor && $actor->id !== $this->id && $actor->isAdmin()) {
            return $actor;
        }

        $candidates = static::query()
            ->whereKeyNot($this->id)
            ->whereIn('role', [self::ROLE_SUPERADMIN, self::ROLE_ADMIN])
            ->whereNull('suspended_at')
            ->orderBy('id')
            ->get();

        return $candidates->firstWhere('role', self::ROLE_SUPERADMIN) ?? $candidates->first();
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class);
    }

    public function folderPermissions(): HasMany
    {
        return $this->hasMany(FolderPermission::class);
    }

    public function roleLevel(): int
    {
        $index = array_search($this->role, self::ROLES, true);

        return $index === false ? 0 : $index;
    }

    public function isAtLeast(string $role): bool
    {
        $index = array_search($role, self::ROLES, true);

        return $index !== false && $this->roleLevel() >= $index;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    /**
     * Site administrators — admin and above.
     */
    public function isAdmin(): bool
    {
        return $this->isAtLeast(self::ROLE_ADMIN);
    }

    /**
     * Approver and above. An approver still only approves in their own teams: see
     * Folder::userCanApprove().
     */
    public function isApprover(): bool
    {
        return $this->isAtLeast(self::ROLE_APPROVER);
    }

    /**
     * Whether this user approves files anywhere, so has a use for the Approvals page.
     * Includes anyone who was temporarily delegated somebody's approval authority.
     */
    public function canApprove(): bool
    {
        return $this->isApprover() || $this->activeDelegators()->contains(fn (User $delegator) => $delegator->isApprover());
    }

    /**
     * Whether this user can approve files that aren't in any folder. Those belong to no
     * team, so that's up to admins (or whoever they delegated to).
     */
    public function canApproveOutsideFolders(): bool
    {
        return $this->isAdmin() || $this->activeDelegators()->contains(fn (User $delegator) => $delegator->isAdmin());
    }

    /**
     * Users who have temporarily delegated their approval authority to this
     * user (e.g. while on leave). Only one level of delegation is honored —
     * a delegate's own delegators are not chained in.
     *
     * @return Collection<int, User>
     */
    public function activeDelegators(): Collection
    {
        return ApprovalDelegation::where('delegate_id', $this->id)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with('delegator')
            ->get()
            ->pluck('delegator')
            ->filter()
            ->values();
    }

    /**
     * This user's own active outgoing delegation, if any.
     */
    public function activeDelegation(): ?ApprovalDelegation
    {
        return ApprovalDelegation::where('delegator_id', $this->id)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = array_map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2));

        return implode('', $initials) ?: '?';
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar ? Storage::disk('public')->url($this->avatar) : null;
    }

    public function hasEnabledTwoFactorAuthentication(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Consume one recovery code, invalidating it for future use. Returns whether the
     * given code matched (case-insensitive, since users often retype these by hand).
     */
    public function consumeTwoFactorRecoveryCode(string $code): bool
    {
        $codes = $this->two_factor_recovery_codes ?? [];
        $normalized = strtoupper(trim($code));
        $index = array_search($normalized, $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $this->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    public static function roleLabel(?string $role): string
    {
        return match ($role) {
            self::ROLE_SUPERADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_APPROVER => 'Approver',
            default => 'User',
        };
    }
}
