<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Laravel') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center bg-gradient-to-b from-primary-900 to-primary-950 px-4 pt-6 sm:pt-0">
            <img src="{{ asset('images/logo-white.png') }}" alt="{{ config('app.name') }}" class="h-14 w-auto">

            <div class="mt-6 w-full overflow-hidden rounded-lg bg-white px-6 py-6 shadow-md sm:max-w-md">
                <div class="flex items-center gap-2">
                    <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                    <h1 class="text-lg font-medium text-gray-900">Password required</h1>
                </div>
                <p class="mt-1 text-sm text-gray-500">This shared link is password-protected.</p>

                <form method="POST" action="{{ route('share.unlock', $token) }}" class="mt-4">
                    @csrf
                    <label for="password" class="sr-only">Password</label>
                    <input
                        type="password"
                        name="password"
                        id="password"
                        autofocus
                        placeholder="Password"
                        class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
                    >
                    @error('password')
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror

                    <button type="submit" class="mt-4 w-full rounded-md bg-primary-700 px-4 py-2 text-sm font-medium text-white hover:bg-primary-600">
                        Unlock
                    </button>
                </form>
            </div>
        </div>
    </body>
</html>
