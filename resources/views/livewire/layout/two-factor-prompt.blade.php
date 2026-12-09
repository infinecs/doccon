<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    /** Days between reminders for someone who hasn't turned on two-factor sign-in. */
    public const REMIND_EVERY_DAYS = 3;

    public bool $show = false;

    public function mount(): void
    {
        $user = Auth::user();

        // Never while they still have to replace their first password: one thing at a time.
        // Right after they have, two_factor_prompted_at is still empty, so it shows then.
        $this->show = $user
            && ! $user->must_change_password
            && ! $user->hasEnabledTwoFactorAuthentication()
            && ! request()->routeIs('profile')
            && ($user->two_factor_prompted_at === null
                || $user->two_factor_prompted_at->lte(now()->subDays(self::REMIND_EVERY_DAYS)));
    }

    public function remindLater(): void
    {
        $this->markPrompted();
        $this->show = false;
    }

    public function setUp(): void
    {
        $this->markPrompted();

        $this->redirect(route('profile', ['setup' => 'two-factor']).'#security');
    }

    protected function markPrompted(): void
    {
        Auth::user()?->forceFill(['two_factor_prompted_at' => now()])->save();
    }
}; ?>

<div>
    @if ($show)
        <div class="fixed inset-0 z-[70] flex items-center justify-center bg-gray-900/50 px-4" role="dialog" aria-modal="true" aria-labelledby="two-factor-prompt-title" x-data @keydown.escape.window="$wire.remindLater()">
            <div class="w-full max-w-md overflow-hidden rounded-xl bg-white shadow-xl">
                <div class="p-6">
                    <div class="flex size-12 items-center justify-center rounded-full bg-primary-50 text-primary-700 ring-1 ring-primary-100">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" /></svg>
                    </div>
                    <h2 id="two-factor-prompt-title" class="mt-4 text-lg font-semibold text-gray-900">Protect your account with Google Authenticator</h2>
                    <p class="mt-1 text-sm text-gray-600">With two-step sign-in, someone who learns your password still can't get in without the code from your phone. It takes about two minutes.</p>

                    <ol class="mt-5 space-y-3">
                        @foreach ([
                            ['Install Google Authenticator', 'Free on the App Store and Google Play.'],
                            ['Scan the QR code', 'In the app, tap + and choose "Scan a QR code".'],
                            ['Enter the 6-digit code', 'From then on, you type a code from the app when you sign in.'],
                        ] as [$title, $text])
                            <li class="flex gap-3">
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-700 text-xs font-semibold text-white">{{ $loop->iteration }}</span>
                                <span class="text-sm"><span class="block font-medium text-gray-900">{{ $title }}</span><span class="block text-gray-500">{{ $text }}</span></span>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <div class="flex flex-col-reverse gap-2 bg-gray-50 px-6 py-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="remindLater" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Remind me later</button>
                    <button type="button" wire:click="setUp" class="rounded-md bg-primary-700 px-4 py-2 text-sm font-medium text-white hover:bg-primary-600">Set it up now</button>
                </div>
            </div>
        </div>
    @endif
</div>
