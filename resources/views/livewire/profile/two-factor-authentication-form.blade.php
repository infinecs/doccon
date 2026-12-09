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

    /** Opened from the sign-in reminder: go straight to the setup steps. */
    public function mount(): void
    {
        if (request()->query('setup') === 'two-factor' && ! Auth::user()->hasEnabledTwoFactorAuthentication()) {
            $this->startEnabling(app(TwoFactorAuthenticator::class));
        }
    }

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
        <p class="mt-1 text-sm text-gray-500">{{ __('Sign in with your password and a code from Google Authenticator on your phone.') }}</p>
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
            <div class="rounded-lg ring-1 ring-gray-200" x-data x-init="setTimeout(() => $el.closest('section').scrollIntoView({ block: 'start', behavior: 'smooth' }), 200)">
                <ol class="divide-y divide-gray-100">
                    <li class="flex gap-4 p-4">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">1</span>
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-gray-900">Install Google Authenticator on your phone</p>
                            <p class="mt-0.5 text-gray-500">It's free. Skip this step if you already have it.</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <a href="https://apps.apple.com/app/google-authenticator/id388497605" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 text-xs font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">iPhone &middot; App Store</a>
                                <a href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 text-xs font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Android &middot; Google Play</a>
                            </div>
                        </div>
                    </li>
                    <li class="flex gap-4 p-4">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">2</span>
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-gray-900">Scan this QR code with the app</p>
                            <p class="mt-0.5 text-gray-500">Open Google Authenticator, tap the <span class="font-semibold">+</span> button, then <span class="font-medium text-gray-700">Scan a QR code</span>, and point your camera at this code.</p>
                            <div class="mt-3 inline-block rounded-md bg-white p-3 ring-1 ring-gray-200">
                                {!! $qrCodeSvg !!}
                            </div>
                            <details class="mt-2 text-gray-500" x-data="{ copied: false }">
                                <summary class="cursor-pointer text-xs font-medium text-primary-700 hover:text-primary-900">Can't scan it? Enter a setup key instead</summary>
                                <div class="mt-2 space-y-1 text-xs">
                                    <p>In the app, tap <span class="font-semibold">+</span> &rarr; <span class="font-medium text-gray-700">Enter a setup key</span>, and fill in:</p>
                                    <p>Account name: <span class="font-medium text-gray-700">{{ auth()->user()->email }}</span></p>
                                    <p class="flex flex-wrap items-center gap-2">Key: <code class="select-all rounded bg-gray-100 px-1.5 py-0.5 font-mono text-gray-800">{{ trim(chunk_split($manualSecret, 4, ' ')) }}</code>
                                        <button type="button" @click="copied = true; try { navigator.clipboard.writeText(@js($manualSecret)) } catch (e) {} setTimeout(() => copied = false, 1200)" class="font-medium text-primary-700 hover:text-primary-900"><span x-show="! copied">Copy</span><span x-show="copied" x-cloak class="text-green-600">Copied!</span></button>
                                    </p>
                                    <p>Type of key: <span class="font-medium text-gray-700">Time based</span></p>
                                </div>
                            </details>
                        </div>
                    </li>
                    <li class="flex gap-4 p-4">
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">3</span>
                        <form wire:submit="confirmTwoFactorAuthentication" class="min-w-0 text-sm">
                            <label for="confirmationCode" class="font-medium text-gray-900">Enter the 6-digit code from the app</label>
                            <p class="mt-0.5 text-gray-500">The app now shows {{ config('app.name') }} with a code that changes every 30 seconds.</p>
                            <x-text-input wire:model="confirmationCode" id="confirmationCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456" class="mt-2 block w-40 text-center font-mono tracking-[0.3em]" />
                            <x-input-error class="mt-2" :messages="$errors->get('confirmationCode')" />

                            <div class="mt-4 flex items-center gap-3">
                                <x-primary-button>{{ __('Turn on') }}</x-primary-button>
                                <button type="button" wire:click="cancelEnabling" class="text-sm font-medium text-gray-600 hover:text-gray-800">Cancel</button>
                            </div>
                        </form>
                    </li>
                </ol>
            </div>
        @elseif (auth()->user()->hasEnabledTwoFactorAuthentication())
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Enabled</span>
                <p class="text-sm text-gray-600">You sign in with your password and a code from your authenticator app.</p>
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
            <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 ring-1 ring-inset ring-amber-200">
                <svg class="mt-0.5 size-5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                <div class="text-sm">
                    <p class="font-medium text-amber-900">Recommended: turn on two-step sign-in</p>
                    <p class="mt-0.5 text-amber-800">Right now your password alone opens your account. With Google Authenticator, signing in also needs a code from your phone.</p>
                    <button type="button" wire:click="startEnabling" class="mt-3 inline-flex items-center rounded-md bg-primary-700 px-4 py-2 text-sm font-medium text-white hover:bg-primary-600">
                        Set up with Google Authenticator
                    </button>
                </div>
            </div>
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
