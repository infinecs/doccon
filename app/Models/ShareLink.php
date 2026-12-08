<?php

namespace App\Models;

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

    protected $fillable = [
        'document_id',
        'folder_id',
        'created_by',
        'expires_at',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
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
     * Set a new random password and return it. Only the hash is stored, so this is
     * the one chance to show it. Look-alike characters (0/O, 1/I/L) are left out.
     */
    public function generatePassword(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $password = '';

        for ($i = 0; $i < 10; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        $this->forceFill(['password_hash' => Hash::make($password)]);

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
