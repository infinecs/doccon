<?php

use App\Services\TwoFactorAuthenticator;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public bool $enabling = false;

    public string $qrCodeSvg = '';

    public string $manualSecret = '';

    public string $confirmationCode = '';

    /** @var array<int, string>|null */
    public ?array $recoveryCodes = null;

    public bool $showDisableModal = false;

    public string $disablePassword = '';

    public function startEnabling(TwoFactorAuthenticator $authenticator): void
    {
        $user = Auth::user();
        $secret = $authenticator->generateSecretKey();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        $this->manualSecret = $secret;
        $this->qrCodeSvg = $authenticator->qrCodeSvg($user, $secret);
        $this->confirmationCode = '';
        $this->enabling = true;
    }

    public function cancelEnabling(): void
    {
        $user = Auth::user();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $user->forceFill(['two_factor_secret' => null])->save();
        }

        $this->reset('enabling', 'qrCodeSvg', 'manualSecret', 'confirmationCode');
    }

    public function confirmTwoFactorAuthentication(TwoFactorAuthenticator $authenticator): void
    {
        $this->validate([
            'confirmationCode' => ['required', 'string'],
        ]);

        $user = Auth::user();

        if (! $user->two_factor_secret || ! $authenticator->verify($user->two_factor_secret, $this->confirmationCode)) {
            $this->addError('confirmationCode', 'That code is invalid or has expired.');

            return;
        }

        $codes = $authenticator->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes,
        ])->save();

        $this->recoveryCodes = $codes;
        $this->reset('enabling', 'qrCodeSvg', 'manualSecret', 'confirmationCode');
    }

    public function dismissRecoveryCodes(): void
    {
        $this->recoveryCodes = null;
    }

    public function regenerateRecoveryCodes(TwoFactorAuthenticator $authenticator): void
    {
        $user = Auth::user();

        abort_unless($user->hasEnabledTwoFactorAuthentication(), 403);

        $codes = $authenticator->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        $this->recoveryCodes = $codes;
    }

    public function confirmDisable(): void
    {
        $this->validate([
            'disablePassword' => ['required', 'string', 'current_password'],
        ]);

        Auth::user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->showDisableModal = false;
        $this->disablePassword = '';
        $this->recoveryCodes = null;
    }
}; ?>

<section>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ __('Two-factor authentication') }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ __('Require a code from an authenticator app in addition to your password.') }}</p>
    </header>

    <div class="mt-6">
        @if ($recoveryCodes)
            <div class="rounded-md bg-amber-50 p-4 ring-1 ring-inset ring-amber-200">
                <p class="text-sm font-medium text-amber-800">Save these recovery codes</p>
                <p class="mt-1 text-sm text-amber-700">Each code can be used once to sign in if you lose access to your authenticator app. Store them somewhere safe — they won't be shown again.</p>
                <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm text-gray-800 sm:grid-cols-4">
                    @foreach ($recoveryCodes as $code)
                        <li class="rounded bg-white px-2 py-1 ring-1 ring-gray-200">{{ $code }}</li>
                    @endforeach
                </ul>
                <button type="button" wire:click="dismissRecoveryCodes" class="mt-4 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    I've saved these codes
                </button>
            </div>
        @elseif ($enabling)
            <div class="max-w-md">
                <p class="text-sm text-gray-600">Scan this QR code with your authenticator app (Google Authenticator, Authy, 1Password, etc.), then enter the 6-digit code it shows.</p>

                <div class="mt-4 inline-block rounded-md bg-white p-3 ring-1 ring-gray-200">
                    {!! $qrCodeSvg !!}
                </div>

                <p class="mt-3 text-xs text-gray-500">Can't scan it? Enter this code manually: <span class="font-mono">{{ $manualSecret }}</span></p>

                <form wire:submit="confirmTwoFactorAuthentication" class="mt-4">
                    <x-input-label for="confirmationCode" value="Confirmation code" />
                    <x-text-input wire:model="confirmationCode" id="confirmationCode" type="text" inputmode="numeric" autocomplete="one-time-code" class="mt-1 block w-full sm:w-48" autofocus />
                    <x-input-error class="mt-2" :messages="$errors->get('confirmationCode')" />

                    <div class="mt-4 flex items-center gap-3">
                        <x-primary-button>{{ __('Confirm') }}</x-primary-button>
                        <button type="button" wire:click="cancelEnabling" class="text-sm font-medium text-gray-600 hover:text-gray-800">Cancel</button>
                    </div>
                </form>
            </div>
        @elseif (auth()->user()->hasEnabledTwoFactorAuthentication())
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Enabled</span>
                <p class="text-sm text-gray-600">Two-factor authentication is protecting your account.</p>
            </div>

            <div class="mt-4 flex items-center gap-3">
                <button type="button" wire:click="regenerateRecoveryCodes" class="rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    Regenerate recovery codes
                </button>
                <button type="button" wire:click="$set('showDisableModal', true)" class="text-sm font-medium text-red-600 hover:text-red-800">
                    Disable
                </button>
            </div>
        @else
            <p class="text-sm text-gray-600">Two-factor authentication is currently disabled.</p>
            <button type="button" wire:click="startEnabling" class="mt-4 inline-flex items-center rounded-md bg-primary-700 px-4 py-2 text-sm font-medium text-white hover:bg-primary-600">
                Enable two-factor authentication
            </button>
        @endif
    </div>

    <x-modal name="disable-two-factor-authentication" :show="$showDisableModal" focusable>
        <form wire:submit="confirmDisable" class="p-6">
            <h2 class="text-lg font-medium text-gray-900">Disable two-factor authentication?</h2>
            <p class="mt-1 text-sm text-gray-600">Enter your password to confirm. Your account will only require a password to sign in from now on.</p>

            <div class="mt-6">
                <x-input-label for="disablePassword" value="Password" class="sr-only" />
                <x-text-input wire:model="disablePassword" id="disablePassword" type="password" class="mt-1 block w-3/4" placeholder="Password" />
                <x-input-error :messages="$errors->get('disablePassword')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button type="button" wire:click="$set('showDisableModal', false)">{{ __('Cancel') }}</x-secondary-button>
                <x-danger-button>{{ __('Disable') }}</x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
