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

        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    $links = [
        ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
        ['route' => 'drive.index', 'label' => 'Drive', 'icon' => 'M3 7a2 2 0 012-2h4l2 2h6a2 2 0 012 2v7a2 2 0 01-2 2H5a2 2 0 01-2-2V7z'],
        ['route' => 'teams.index', 'label' => 'Teams', 'icon' => 'M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z'],
    ];
    if (auth()->user()->canApprove()) {
        $links[] = ['route' => 'drive.approvals', 'label' => 'Approvals', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'];
    }
    if (auth()->user()->isAdmin()) {
        $links[] = ['route' => 'admin.users', 'label' => 'Users', 'icon' => 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8zm6 6a4 4 0 10-8 0'];
    }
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
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    class="fixed inset-y-0 left-0 z-50 flex h-screen w-64 shrink-0 flex-col bg-primary-950 transition-transform duration-200 ease-in-out sm:static sm:translate-x-0"
>
    <div class="flex h-16 shrink-0 items-center justify-between px-5">
        <a href="{{ route('dashboard') }}" wire:navigate>
            <img src="{{ asset('images/logo-white.png') }}" alt="{{ config('app.name') }}" class="h-7 w-auto">
        </a>
        <button @click="sidebarOpen = false" class="text-primary-300 hover:text-white sm:hidden">
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        @foreach ($links as $link)
            @php $active = request()->routeIs($link['route']); @endphp
            <a
                href="{{ route($link['route']) }}"
                wire:navigate
                class="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition {{ $active ? 'bg-primary-800 text-white' : 'text-primary-200 hover:bg-primary-900 hover:text-white' }}"
            >
                <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" /></svg>
                {{ __($link['label']) }}
            </a>
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-primary-900 p-3" x-data="{ open: false }">
        <div class="relative">
            <button @click="open = ! open" @click.outside="open = false" class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-left hover:bg-primary-900">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-700 text-sm font-semibold text-white">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-white">{{ auth()->user()->name }}</p>
                    <p class="truncate text-xs text-primary-300">{{ auth()->user()->email }}</p>
                </div>
                <svg class="size-4 shrink-0 text-primary-300" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
            </button>

            <div
                x-show="open"
                x-transition
                style="display: none;"
                class="absolute bottom-full left-0 mb-2 w-full overflow-hidden rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5"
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
