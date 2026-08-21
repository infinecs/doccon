<?php

use App\Models\User;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public string $code = '';

    public bool $usingRecoveryCode = false;

    public function mount(): void
    {
        if (! session()->has('login.id')) {
            $this->redirect(route('login'), navigate: true);
        }
    }

    public function toggleRecoveryCode(): void
    {
        $this->usingRecoveryCode = ! $this->usingRecoveryCode;
        $this->code = '';
        $this->resetErrorBag();
    }

    public function authenticate(TwoFactorAuthenticator $authenticator): void
    {
        $this->validate([
            'code' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited();

        $user = User::find(session('login.id'));

        if (! $user) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $valid = $this->usingRecoveryCode
            ? $user->consumeTwoFactorRecoveryCode($this->code)
            : $authenticator->verify($user->two_factor_secret, $this->code);

        if (! $valid) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'code' => 'That code is invalid.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        Auth::login($user, (bool) session('login.remember', false));

        Session::forget(['login.id', 'login.remember']);
        Session::regenerate();

        $this->redirectIntended(default: route('drive.index', absolute: false), navigate: true);
    }

    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'code' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    protected function throttleKey(): string
    {
        return Str::transliterate('two-factor|'.session('login.id').'|'.request()->ip());
    }
}; ?>

<div>
    <div class="mb-4 text-sm text-gray-600">
        @if ($usingRecoveryCode)
            {{ __('Enter one of your recovery codes.') }}
        @else
            {{ __('Enter the 6-digit code from your authenticator app.') }}
        @endif
    </div>

    <form wire:submit="authenticate">
        <div>
            <x-input-label for="code" :value="$usingRecoveryCode ? __('Recovery code') : __('Authentication code')" />

            <x-text-input
                wire:model="code"
                id="code"
                class="block mt-1 w-full"
                type="text"
                inputmode="{{ $usingRecoveryCode ? 'text' : 'numeric' }}"
                autocomplete="one-time-code"
                autofocus
            />

            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between mt-4">
            <button type="button" wire:click="toggleRecoveryCode" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                @if ($usingRecoveryCode)
                    {{ __('Use an authentication code instead') }}
                @else
                    {{ __('Use a recovery code instead') }}
                @endif
            </button>

            <x-primary-button class="ms-3">
                {{ __('Verify') }}
            </x-primary-button>
        </div>
    </form>
</div>
