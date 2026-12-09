<x-app-layout>
    @php
        $user = auth()->user();
        $sections = [
            'account' => ['label' => 'Account', 'icon' => 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z'],
            'security' => ['label' => 'Security', 'icon' => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z'],
            'notifications' => ['label' => 'Notifications', 'icon' => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0'],
        ];
    @endphp

    <div
        class="py-8"
        @if ($user->must_change_password) @password-updated.window="location.href = @js(route('drive.index'))" @endif
        x-data="{
            tab: @js($user->must_change_password ? 'security' : 'account'),
            init() {
                const fromHash = location.hash.slice(1);
                if (@js(array_keys($sections)).includes(fromHash)) this.tab = fromHash;
            },
            show(name) {
                this.tab = name;
                history.replaceState(null, '', '#' + name);
            },
        }"
    >
        <div class="mx-auto max-w-5xl sm:px-6 lg:px-8">
            <div class="px-4 sm:px-0">
                <h1 class="text-xl font-semibold text-gray-900">Profile</h1>
                <p class="mt-1 text-sm text-gray-500">Your account details, sign-in security and email preferences.</p>
            </div>

            @if ($user->must_change_password)
                <div class="mx-4 mt-6 flex items-start gap-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-inset ring-amber-200 sm:mx-0">
                    <svg class="mt-0.5 size-5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                    <p><span class="font-medium">Choose your own password to continue.</span> The password you signed in with was set by an administrator. Enter it as your current password below, then pick a new one.</p>
                </div>
            @endif

            <div class="mt-6 grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                <aside class="px-4 sm:px-0">
                    <div class="flex items-center gap-3 rounded-lg bg-white p-3 ring-1 ring-gray-200">
                        @if ($user->avatar)
                            <img src="{{ $user->avatarUrl() }}" alt="" class="size-10 shrink-0 rounded-full object-cover">
                        @else
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">{{ $user->initials() }}</div>
                        @endif
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-gray-900">{{ $user->name }}</p>
                            <p class="truncate text-xs text-gray-500">{{ \App\Models\User::roleLabel($user->role) }}{{ $user->department ? ' · '.$user->department : '' }}</p>
                        </div>
                    </div>

                    <nav class="mt-3 flex gap-1 overflow-x-auto lg:flex-col" aria-label="Profile sections">
                        @foreach ($sections as $key => $section)
                            <button
                                type="button"
                                @click="show('{{ $key }}')"
                                :class="tab === '{{ $key }}' ? 'bg-white text-gray-900 ring-1 ring-gray-200' : 'text-gray-600 hover:bg-white/60 hover:text-gray-900'"
                                :aria-current="tab === '{{ $key }}' ? 'page' : null"
                                class="flex shrink-0 items-center gap-2.5 rounded-md px-3 py-2 text-left text-sm font-medium"
                            >
                                <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $section['icon'] }}" /></svg>
                                {{ $section['label'] }}
                            </button>
                        @endforeach
                    </nav>

                    <dl class="mt-4 hidden space-y-1 px-3 text-xs text-gray-500 lg:block">
                        <div class="flex justify-between gap-2"><dt>Member since</dt><dd class="text-gray-700">{{ $user->created_at->format('M Y') }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Last login</dt><dd class="text-gray-700">{{ $user->last_login_at?->diffForHumans() ?? 'This session' }}</dd></div>
                    </dl>
                </aside>

                <div class="min-w-0">
                    <div x-show="tab === 'account'" class="divide-y divide-gray-100 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                        <div class="p-6"><livewire:profile.update-avatar-form /></div>
                        <div class="p-6"><livewire:profile.update-profile-information-form /></div>
                        <div class="p-6"><livewire:profile.delete-user-form /></div>
                    </div>

                    <div x-show="tab === 'security'" x-cloak class="divide-y divide-gray-100 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                        <div class="p-6"><livewire:profile.update-password-form /></div>
                        <div class="p-6"><livewire:profile.two-factor-authentication-form /></div>
                        <div class="p-6"><livewire:profile.browser-sessions-form /></div>
                    </div>

                    <div x-show="tab === 'notifications'" x-cloak class="bg-white ring-1 ring-gray-200 sm:rounded-lg">
                        <div class="p-6"><livewire:profile.update-notification-preferences-form /></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
