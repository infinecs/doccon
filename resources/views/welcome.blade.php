<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name') }}</title>

        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Styles -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="antialiased font-sans">
        <div class="min-h-screen bg-gradient-to-b from-primary-950 via-primary-900 to-primary-800">
            <div class="relative w-full max-w-7xl mx-auto px-6">
                <header class="flex items-center justify-between py-8">
                    <img src="{{ asset('images/logo-white.png') }}" alt="{{ config('app.name') }}" class="h-9 w-auto">

                    @if (Route::has('login'))
                        <livewire:welcome.navigation />
                    @endif
                </header>

                <main class="flex flex-col items-center justify-center text-center py-24 sm:py-32">
                    <h1 class="text-4xl sm:text-5xl font-bold tracking-tight text-white">
                        {{ config('app.name') }}
                    </h1>
                    <p class="mt-4 max-w-xl text-lg text-primary-200">
                        Sign in to your account to get started.
                    </p>

                    <div class="mt-10 flex items-center gap-4">
                        @auth
                            <a href="{{ url('/dashboard') }}" class="rounded-md px-6 py-3 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-500 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400">
                                Go to Dashboard
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="rounded-md px-6 py-3 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-500 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400">
                                Log in
                            </a>

                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" class="rounded-md px-6 py-3 text-sm font-semibold text-primary-100 ring-1 ring-primary-400/40 hover:text-white hover:ring-primary-300 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400">
                                    Create an account
                                </a>
                            @endif
                        @endauth
                    </div>
                </main>

                <footer class="py-10 text-center text-sm text-primary-300/70">
                    &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                </footer>
            </div>
        </div>
    </body>
</html>
