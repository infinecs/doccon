<?php

namespace App\Listeners;

use App\Models\LoginActivity;
use Illuminate\Auth\Events\Login;

class RecordLastLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;

        // An administrator chose the password for every account, so on the very first
        // sign-in the person must replace it with their own.
        if ($user->last_login_at === null) {
            $user->must_change_password = true;
        }

        $user->forceFill(['last_login_at' => now()])->save();

        LoginActivity::create([
            'user_id' => $user->id,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
