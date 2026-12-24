<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect(url('/'), navigate: true);
    }
}; ?>

@php
    $links = [
        ['route' => 'drive.index', 'label' => 'Drive', 'icon' => 'M3 7a2 2 0 012-2h4l2 2h6a2 2 0 012 2v7a2 2 0 01-2 2H5a2 2 0 01-2-2V7z'],
        ['route' => 'documents.index', 'label' => 'Document list', 'icon' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01'],
        ['route' => 'teams.index', 'label' => 'Teams', 'icon' => 'M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z'],
        ['route' => 'drive.trash', 'label' => 'Trash', 'icon' => 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16'],
    ];
    if (auth()->user()->canApprove()) {
        $links[] = ['route' => 'drive.approvals', 'label' => 'Approvals', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'];
    }

    $adminLinks = [];
    if (auth()->user()->isAdmin()) {
        $adminLinks[] = ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'M4 5a1 1 0 011-1h4a1 1 0 011 1v5a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm10 0a1 1 0 011-1h4a1 1 0 011 1v2a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 16a1 1 0 011-1h4a1 1 0 011 1v3a1 1 0 01-1 1H5a1 1 0 01-1-1v-3zm10-3a1 1 0 011-1h4a1 1 0 011 1v6a1 1 0 01-1 1h-4a1 1 0 01-1-1v-6z'];
        $adminLinks[] = ['route' => 'admin.users', 'label' => 'Users', 'icon' => 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8zm6 6a4 4 0 10-8 0'];
        $adminLinks[] = ['route' => 'admin.audit-log', 'label' => 'Audit log', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];
    }

    $navLinkBase = 'group relative flex items-center rounded-md py-2 text-sm font-medium border-l-2 transition';
@endphp

<div>
    <div
        x-show="sidebarOpen"
        x-transition.opacity
        @click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-gray-900/50 sm:hidden"
        style="display: none;"
    ></div>

    <aside
    x-cloak
    :class="[
        sidebarOpen ? 'translate-x-0' : '-translate-x-full',
        sidebarCollapsed ? 'sm:w-16' : 'sm:w-64',
        darkMode ? 'bg-zinc-900' : 'bg-white border-r border-gray-200',
    ]"
    class="fixed inset-y-0 left-0 z-50 flex h-screen w-64 shrink-0 flex-col transition-all duration-200 ease-in-out sm:sticky sm:top-0 sm:translate-x-0"
>
    <div class="flex h-16 shrink-0 items-center gap-2 px-3" :class="sidebarCollapsed && 'sm:justify-center sm:px-0'">
        <button
            @click="sidebarCollapsed = ! sidebarCollapsed"
            title="Collapse menu"
            class="hidden shrink-0 rounded-md p-2 sm:inline-flex"
            :class="darkMode ? 'text-zinc-400 hover:bg-white/5 hover:text-white' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900'"
        >
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
        </button>

        <a href="{{ route('drive.index') }}" wire:navigate class="min-w-0" :class="sidebarCollapsed && 'sm:hidden'">
            <img :src="darkMode ? @js(asset('images/logo-white.png')) : @js(asset('images/logo.png'))" alt="{{ config('app.name') }}" class="h-7 w-auto">
        </a>

        <div class="ml-auto flex items-center gap-1" :class="sidebarCollapsed && 'sm:hidden'">
            <button
                @click="darkMode = ! darkMode"
                title="Toggle theme"
                class="rounded-md p-1.5"
                :class="darkMode ? 'text-zinc-400 hover:bg-white/5 hover:text-white' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900'"
            >
                <svg x-show="darkMode" class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                <svg x-show="! darkMode" x-cloak class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
            </button>
            <livewire:layout.notifications :dark="true" />
            <button
                @click="sidebarOpen = false"
                class="sm:hidden"
                :class="darkMode ? 'text-zinc-400 hover:text-white' : 'text-gray-500 hover:text-gray-900'"
            >
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
    </div>

    <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-4">
        <button
            type="button"
            @click="paletteOpen = true"
            title="Search (Ctrl/Cmd+K)"
            class="flex w-full items-center rounded-md py-2 text-sm font-medium transition"
            :class="[
                sidebarCollapsed ? 'sm:justify-center sm:px-2.5' : 'gap-3 px-3',
                darkMode ? 'text-zinc-400 hover:bg-white/5 hover:text-white' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900',
            ]"
        >
            <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
            <span :class="sidebarCollapsed && 'sm:hidden'">Search</span>
            <kbd
                class="ml-auto shrink-0 rounded border px-1.5 py-0.5 text-xs"
                :class="[sidebarCollapsed && 'sm:hidden', darkMode ? 'border-white/10 text-zinc-500' : 'border-gray-200 text-gray-400']"
            >Ctrl K</kbd>
        </button>

        <div class="space-y-1">
            <p class="px-3 text-xs font-semibold uppercase tracking-wide" :class="[sidebarCollapsed && 'sm:hidden', darkMode ? 'text-zinc-500' : 'text-gray-400']">Menu</p>
            @foreach ($links as $link)
                @php $active = request()->routeIs($link['route'], $link['route'].'.*'); @endphp
                <a
                    href="{{ route($link['route']) }}"
                    wire:navigate
                    title="{{ __($link['label']) }}"
                    class="{{ $navLinkBase }}"
                    :class="[
                        sidebarCollapsed ? 'sm:justify-center sm:px-2.5' : 'gap-3 px-3',
                        {{ $active ? 'true' : 'false' }}
                            ? (darkMode ? 'border-cyan-400 bg-white/5 text-white' : 'border-primary-600 bg-primary-50 text-primary-700')
                            : (darkMode ? 'border-transparent text-zinc-400 hover:bg-white/5 hover:text-white' : 'border-transparent text-gray-600 hover:bg-gray-100 hover:text-gray-900'),
                    ]"
                >
                    <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" /></svg>
                    <span :class="sidebarCollapsed && 'sm:hidden'">{{ __($link['label']) }}</span>
                </a>
            @endforeach
        </div>

        @if (count($adminLinks) > 0)
            <div class="space-y-1 border-t pt-4" :class="darkMode ? 'border-white/10' : 'border-gray-200'">
                <p class="px-3 text-xs font-semibold uppercase tracking-wide" :class="[sidebarCollapsed && 'sm:hidden', darkMode ? 'text-zinc-500' : 'text-gray-400']">Admin</p>
                @foreach ($adminLinks as $link)
                    @php $active = request()->routeIs($link['route'], $link['route'].'.*'); @endphp
                    <a
                        href="{{ route($link['route']) }}"
                        wire:navigate
                        title="{{ __($link['label']) }}"
                        class="{{ $navLinkBase }}"
                        :class="[
                            sidebarCollapsed ? 'sm:justify-center sm:px-2.5' : 'gap-3 px-3',
                            {{ $active ? 'true' : 'false' }}
                                ? (darkMode ? 'border-cyan-400 bg-white/5 text-white' : 'border-primary-600 bg-primary-50 text-primary-700')
                                : (darkMode ? 'border-transparent text-zinc-400 hover:bg-white/5 hover:text-white' : 'border-transparent text-gray-600 hover:bg-gray-100 hover:text-gray-900'),
                        ]"
                    >
                        <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" /></svg>
                        <span :class="sidebarCollapsed && 'sm:hidden'">{{ __($link['label']) }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </nav>

    <div class="shrink-0 border-t p-3" :class="darkMode ? 'border-white/10' : 'border-gray-200'" x-data="{ open: false }">
        <div class="relative">
            <button
                @click="open = ! open"
                @click.outside="open = false"
                class="flex w-full items-center gap-3 rounded-md py-2 text-left"
                :class="[sidebarCollapsed ? 'sm:justify-center sm:px-0' : 'px-2', darkMode ? 'hover:bg-white/5' : 'hover:bg-gray-100']"
            >
                @if (auth()->user()->avatar)
                    <img src="{{ auth()->user()->avatarUrl() }}" class="size-9 shrink-0 rounded-full object-cover">
                @else
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">
                        {{ auth()->user()->initials() }}
                    </div>
                @endif
                <div class="min-w-0 flex-1" :class="sidebarCollapsed && 'sm:hidden'">
                    <p class="truncate text-sm font-medium" :class="darkMode ? 'text-white' : 'text-gray-900'">{{ auth()->user()->name }}</p>
                    <p class="truncate text-xs" :class="darkMode ? 'text-zinc-400' : 'text-gray-500'">{{ auth()->user()->email }}</p>
                </div>
                <svg class="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" :class="[sidebarCollapsed && 'sm:hidden', darkMode ? 'text-zinc-400' : 'text-gray-400']"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
            </button>

            <div
                x-show="open"
                x-transition
                style="display: none;"
                class="absolute w-56 overflow-hidden rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5"
                :class="sidebarCollapsed ? 'sm:bottom-0 sm:left-full sm:ml-2' : 'bottom-full left-0 mb-2 w-full'"
            >
                <a href="{{ route('profile') }}" wire:navigate class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                    {{ __('Profile') }}
                </a>
                <button wire:click="logout" class="block w-full px-4 py-2 text-start text-sm text-gray-700 hover:bg-gray-100">
                    {{ __('Log Out') }}
                </button>
            </div>
        </div>
    </div>
    </aside>
</div>
