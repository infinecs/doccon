<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_STAFF = 'staff';

    public const ROLE_USER = 'user';

    /**
     * Ordered from lowest to highest privilege.
     *
     * @var array<int, string>
     */
    public const ROLES = [
        self::ROLE_USER,
        self::ROLE_STAFF,
        self::ROLE_MANAGER,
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
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
        ];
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
     * Manager and above are eligible to be assigned as folder approvers.
     */
    public function isManager(): bool
    {
        return $this->isAtLeast(self::ROLE_MANAGER);
    }

    /**
     * Whether this user can approve or reject pending document uploads
     * that have no folder-specific approvers configured.
     */
    public function canApprove(): bool
    {
        return $this->isManager();
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_SUPERADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_MANAGER => 'Manager',
            self::ROLE_STAFF => 'Staff',
            default => 'User',
        };
    }
}
