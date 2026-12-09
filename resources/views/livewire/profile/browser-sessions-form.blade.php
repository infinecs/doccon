<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public string $password = '';

    #[Computed]
    public function sessions()
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        $currentId = session()->getId();

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->get()
            ->map(function ($session) use ($currentId) {
                $agent = $this->parseAgent($session->user_agent);

                return (object) [
                    'id' => $session->id,
                    'ip_address' => $session->ip_address,
                    'is_current_device' => $session->id === $currentId,
                    'last_active' => \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity),
                    'platform' => $agent['platform'],
                    'browser' => $agent['browser'],
                ];
            });
    }

    /**
     * @return array{platform: string, browser: string}
     */
    protected function parseAgent(?string $userAgent): array
    {
        $userAgent = $userAgent ?? '';

        $platform = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown device',
        };

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') && ! str_contains($userAgent, 'Chrome') => 'Safari',
            $userAgent === '' => '',
            default => 'Unknown browser',
        };

        return ['platform' => $platform, 'browser' => $browser];
    }

    public function confirmLogoutOtherSessions(): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->where('id', '!=', session()->getId())
            ->delete();

        $this->password = '';
        $this->dispatch('close');
        $this->dispatch('other-sessions-logged-out');
        unset($this->sessions);
    }
}; ?>

<section>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ __('Browser sessions') }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ __('Manage and log out your active sessions on other browsers and devices.') }}</p>
    </header>

    <div class="mt-6">
        @if ($this->sessions->isEmpty())
            <p class="text-sm text-gray-500">Session tracking isn't available in this environment.</p>
        @else
            <ul class="space-y-3">
                @foreach ($this->sessions as $session)
                    <li class="flex items-center gap-3 text-sm">
                        <svg class="size-6 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            @if (in_array($session->platform, ['iPhone', 'Android'], true))
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
                            @else
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" />
                            @endif
                        </svg>
                        <div class="min-w-0 flex-1">
                            <p class="text-gray-900">
                                {{ $session->platform }}{{ $session->browser ? ' · '.$session->browser : '' }}
                                <span class="text-gray-400">&middot; {{ $session->ip_address ?? 'Unknown IP' }}</span>
                            </p>
                            <p class="text-xs text-gray-500">
                                @if ($session->is_current_device)
                                    <span class="font-medium text-green-700">This device</span>
                                @else
                                    Last active {{ $session->last_active->diffForHumans() }}
                                @endif
                            </p>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($this->sessions->count() > 1)
                <button
                    type="button"
                    x-data=""
                    x-on:click.prevent="$dispatch('open-modal', 'confirm-logout-other-sessions')"
                    class="mt-4 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50"
                >
                    Log out other browser sessions
                </button>
            @endif
        @endif

        <x-action-message class="mt-4" on="other-sessions-logged-out">{{ __('Done. Other sessions have been logged out.') }}</x-action-message>
    </div>

    <x-modal name="confirm-logout-other-sessions" :show="$errors->has('password')" focusable>
        <form wire:submit="confirmLogoutOtherSessions" class="p-6">
            <h2 class="text-lg font-medium text-gray-900">Log out other browser sessions?</h2>
            <p class="mt-1 text-sm text-gray-600">Enter your password to confirm. This device stays signed in.</p>

            <div class="mt-6">
                <x-input-label for="sessionsPassword" value="Password" class="sr-only" />
                <x-text-input wire:model="password" id="sessionsPassword" type="password" class="mt-1 block w-3/4" placeholder="Password" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button type="button" x-on:click="$dispatch('close')">{{ __('Cancel') }}</x-secondary-button>
                <x-primary-button>{{ __('Log out other sessions') }}</x-primary-button>
            </div>
        </form>
    </x-modal>
</section>
