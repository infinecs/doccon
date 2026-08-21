<x-app-layout>
    <div class="py-8">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <h1 class="text-xl font-semibold text-gray-900">Profile</h1>
            <p class="mt-1 text-sm text-gray-500">Manage your account information, photo, and security settings.</p>

            {{-- Summary card --}}
            <div class="mt-6 flex flex-col items-start gap-5 rounded-lg bg-white p-6 ring-1 ring-gray-200 sm:flex-row sm:items-center">
                @if (auth()->user()->avatar)
                    <img src="{{ auth()->user()->avatarUrl() }}" class="size-20 shrink-0 rounded-full object-cover ring-1 ring-gray-200">
                @else
                    <div class="flex size-20 shrink-0 items-center justify-center rounded-full bg-primary-700 text-2xl font-semibold text-white">
                        {{ auth()->user()->initials() }}
                    </div>
                @endif

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold text-gray-900">{{ auth()->user()->name }}</h2>
                        <span class="inline-flex items-center rounded-full bg-primary-50 px-2.5 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-200">
                            {{ \App\Models\User::roleLabel(auth()->user()->role) }}
                        </span>
                        @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! auth()->user()->hasVerifiedEmail())
                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">
                                Email unverified
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 truncate text-sm text-gray-500">{{ auth()->user()->email }}</p>
                    @if (auth()->user()->job_title || auth()->user()->department)
                        <p class="mt-0.5 truncate text-sm text-gray-500">
                            {{ auth()->user()->job_title }}{{ auth()->user()->job_title && auth()->user()->department ? ' · ' : '' }}{{ auth()->user()->department }}
                        </p>
                    @endif
                </div>

                <dl class="grid shrink-0 grid-cols-2 gap-x-6 gap-y-1 text-sm sm:text-right">
                    <dt class="text-gray-500">Member since</dt>
                    <dd class="text-gray-900">{{ auth()->user()->created_at->format('M Y') }}</dd>
                    <dt class="text-gray-500">Last login</dt>
                    <dd class="text-gray-900">{{ auth()->user()->last_login_at?->diffForHumans() ?? 'This session' }}</dd>
                </dl>
            </div>

            <div class="mt-6 space-y-6">
                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.update-avatar-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.update-profile-information-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.update-password-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.two-factor-authentication-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.browser-sessions-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-gray-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <livewire:profile.update-notification-preferences-form />
                    </div>
                </div>

                <div class="p-4 sm:p-8 bg-white ring-1 ring-red-200 sm:rounded-lg">
                    <div class="max-w-xl">
                        <p class="text-xs font-semibold uppercase tracking-wide text-red-600">Danger zone</p>
                        <div class="mt-3">
                            <livewire:profile.delete-user-form />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
