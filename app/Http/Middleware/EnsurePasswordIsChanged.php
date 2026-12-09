<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Someone signed in with a temporary password can only use the profile page
     * (to choose their own password) until they have done so, and can log out.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::user()?->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('profile', 'logout', 'livewire.*') || $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        return redirect()->to(route('profile').'#security')
            ->with('status', 'Please choose a new password to continue.');
    }
}
