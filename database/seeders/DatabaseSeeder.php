<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Create the first super admin. Does nothing once there is one, so it can run on
     * every deployment without resetting anybody's password.
     */
    public function run(): void
    {
        if (User::where('role', User::ROLE_SUPERADMIN)->exists()) {
            return;
        }

        // This file is public, so a real server gets a password nobody can look up.
        $password = app()->environment('local') ? 'password' : Str::password(16, symbols: false);

        User::updateOrCreate(
            ['email' => 'faris.razhi@infinecs.com'],
            [
                'name' => 'Faris Razhi',
                'password' => Hash::make($password),
                'role' => User::ROLE_SUPERADMIN,
                'email_verified_at' => now(),
            ]
        );

        $this->command?->warn("Super admin created: faris.razhi@infinecs.com / {$password}");
        $this->command?->warn('This password is shown only once. Log in and change it on the Profile page.');
    }
}
