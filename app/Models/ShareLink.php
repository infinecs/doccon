<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ShareLink extends Model
{
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    /** Passwords older than this are flagged with advice to change them. */
    public const PASSWORD_MAX_AGE_DAYS = 90;

    protected $fillable = [
        'document_id',
        'folder_id',
        'created_by',
        'expires_at',
        'visibility',
    ];

    protected $hidden = [
        'password_hash',
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'password_encrypted' => 'encrypted',
            'password_changed_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ShareLink $link) {
            if (! $link->token) {
                do {
                    $token = Str::random(40);
                } while (static::where('token', $token)->exists());

                $link->token = $token;
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function authorizedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'share_link_user')->withTimestamps();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isPrivate(): bool
    {
        return $this->visibility === self::VISIBILITY_PRIVATE;
    }

    public function hasPassword(): bool
    {
        return $this->password_hash !== null;
    }

    /**
     * Set the password. The hash is what visitors are checked against; the encrypted
     * copy lets the people who manage the link see it again.
     */
    public function setPassword(string $password): void
    {
        $this->forceFill([
            'password_hash' => Hash::make($password),
            'password_encrypted' => $password,
            'password_changed_at' => now(),
        ]);
    }

    /**
     * The password as it was set, or null when there is none or it can't be shown
     * (set before copies were kept, or encrypted with an earlier app key).
     */
    public function currentPassword(): ?string
    {
        if (! $this->hasPassword() || ($this->attributes['password_encrypted'] ?? null) === null) {
            return null;
        }

        try {
            return $this->password_encrypted;
        } catch (DecryptException) {
            return null;
        }
    }

    public function canShowPassword(): bool
    {
        return $this->hasPassword() && ($this->attributes['password_encrypted'] ?? null) !== null;
    }

    /** Whether the password has been in use long enough that it should be changed. */
    public function passwordIsOld(): bool
    {
        return $this->hasPassword()
            && ($this->password_changed_at === null
                || $this->password_changed_at->lte(now()->subDays(self::PASSWORD_MAX_AGE_DAYS)));
    }

    /**
     * Set a new random password and return it, e.g. to show it straight away.
     * Look-alike characters (0/O, 1/I/L) are left out.
     */
    public function generatePassword(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $password = '';

        for ($i = 0; $i < 10; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        $this->setPassword($password);

        return $password;
    }

    /**
     * Remembered in the visitor's session once they enter the password. Changes with
     * the password, so setting a new one locks out everybody who used the old one.
     */
    public function unlockFingerprint(): string
    {
        return hash('sha256', $this->token.'|'.$this->password_hash);
    }

    public function verifyPassword(string $password): bool
    {
        return $this->password_hash !== null && Hash::check($password, $this->password_hash);
    }

    /**
     * Whether the given (already authenticated) user may open this link by being signed
     * in. Private links: the creator, an admin, or someone on the allow-list. Other
     * links: anyone whose account can already open the shared file or folder.
     */
    public function isAuthorized(User $user): bool
    {
        if (! $this->isPrivate()) {
            $shared = $this->document ?? $this->folder;

            return $shared !== null && Gate::forUser($user)->allows('view', $shared);
        }

        return $user->id === $this->created_by
            || $user->isAdmin()
            || $this->authorizedUsers()->where('users.id', $user->id)->exists();
    }

    public function recordAccess(): void
    {
        $this->forceFill([
            'last_accessed_at' => now(),
            'access_count' => $this->access_count + 1,
        ])->save();
    }
}
