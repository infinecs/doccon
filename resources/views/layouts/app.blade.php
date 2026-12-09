<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div
            x-data="{
                sidebarOpen: false,
                sidebarCollapsed: localStorage.getItem('sidebar-collapsed') === '1',
                darkMode: localStorage.getItem('sidebar-theme') !== 'light',
                paletteOpen: false,
            }"
            x-effect="localStorage.setItem('sidebar-collapsed', sidebarCollapsed ? '1' : '0'); localStorage.setItem('sidebar-theme', darkMode ? 'dark' : 'light')"
            class="flex min-h-screen bg-gray-100"
        >
            <livewire:layout.navigation />
            <livewire:command-palette />
            <livewire:layout.two-factor-prompt />

            <div class="flex min-w-0 flex-1 flex-col">
                <!-- Mobile top bar -->
                <div class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-3 border-b border-gray-200 bg-white px-4 sm:hidden">
                    <button @click="sidebarOpen = true; sidebarCollapsed = false" class="text-gray-500 hover:text-gray-700">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                    </button>
                    <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-6 w-auto">
                    <div class="ml-auto text-gray-500">
                        <livewire:layout.notifications />
                    </div>
                </div>

                <!-- Page Heading -->
                @if (isset($header))
                    <header class="bg-white shadow-sm">
                        <div class="px-4 py-6 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endif

                <!-- Page Content -->
                <main class="flex-1">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
