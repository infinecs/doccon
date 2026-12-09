<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }}</title>
        <meta name="description" content="Controlled documents in one place: version approval, read confirmations, secure sharing and a full audit trail.">
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white font-sans text-gray-900 antialiased">
        @php
            $features = [
                ['Version approval', 'Changes go live only after sign-off.', 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'bg-blue-50 text-blue-600 ring-blue-100'],
                ['Read confirmations', 'See who has read each version.', 'M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z M15 12a3 3 0 11-6 0 3 3 0 016 0z', 'bg-violet-50 text-violet-600 ring-violet-100'],
                ['Secure sharing', 'Password-protected links that expire.', 'M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244', 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
                ['Full audit trail', 'Who did what, and when.', 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z', 'bg-amber-50 text-amber-600 ring-amber-100'],
            ];
            $steps = [
                ['Upload', 'bg-primary-700'],
                ['Review', 'bg-primary-700'],
                ['Publish', 'bg-primary-700'],
            ];
            $rows = [
                ['PDF', 'bg-red-50 text-red-700', 'QM-001 Quality Manual', 'Approved', 'bg-green-50 text-green-700 ring-green-200'],
                ['DOCX', 'bg-blue-50 text-blue-700', 'SOP-04 Document Control', 'Pending v3', 'bg-amber-50 text-amber-700 ring-amber-200'],
                ['XLSX', 'bg-green-50 text-green-700', 'F-12 Training Record', 'Approved', 'bg-green-50 text-green-700 ring-green-200'],
                ['PDF', 'bg-red-50 text-red-700', 'WI-07 Calibration', 'Please read', 'bg-primary-50 text-primary-700 ring-primary-200'],
            ];
        @endphp

        <div class="relative overflow-hidden bg-gradient-to-br from-primary-950 via-primary-800 to-indigo-800">
            <div class="pointer-events-none absolute -left-32 -top-32 size-[28rem] rounded-full bg-sky-400/15 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-40 right-0 size-[32rem] rounded-full bg-violet-500/15 blur-3xl"></div>

            <header class="relative mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
                <img src="{{ asset('images/logo-white.png') }}" alt="{{ config('app.name') }}" class="h-12 w-auto sm:h-14">
                @if (Route::has('login'))
                    <livewire:welcome.navigation />
                @endif
            </header>

            <section class="relative mx-auto grid max-w-6xl items-center gap-12 px-6 pb-20 pt-10 lg:grid-cols-2 lg:pb-28 lg:pt-16">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-widest text-sky-300">Document control</p>
                    <h1 class="mt-3 text-4xl font-bold tracking-tight text-white sm:text-5xl">Every document <span class="bg-gradient-to-r from-sky-300 to-sky-100 bg-clip-text text-transparent">approved, current</span> and accounted for.</h1>
                    <p class="mt-5 max-w-lg text-lg leading-relaxed text-blue-100">
                        {{ config('app.name') }} keeps your controlled documents in one place, with version approval, read confirmations and a complete audit trail.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-4">
                        @auth
                            <a href="{{ route('drive.index') }}" class="rounded-md bg-white px-5 py-3 text-sm font-semibold text-primary-800 shadow-sm hover:bg-primary-50">Go to Drive</a>
                        @else
                            <a href="{{ route('login') }}" class="rounded-md bg-white px-5 py-3 text-sm font-semibold text-primary-800 shadow-sm hover:bg-primary-50">Log in</a>
                            <p class="text-sm text-blue-100/80">Accounts are created by your administrator.</p>
                        @endauth
                    </div>
                </div>

                <div class="relative" aria-hidden="true">
                    <div class="overflow-hidden rounded-xl bg-white shadow-2xl shadow-blue-950/40 ring-1 ring-white/20">
                        <div class="flex items-center gap-1.5 border-b border-gray-100 bg-gray-50 px-4 py-2.5">
                            <span class="size-2.5 rounded-full bg-gray-300"></span><span class="size-2.5 rounded-full bg-gray-300"></span><span class="size-2.5 rounded-full bg-gray-300"></span>
                            <span class="ml-3 text-xs text-gray-500">Drive &rsaquo; ISO &rsaquo; Procedures</span>
                        </div>
                        <ul class="divide-y divide-gray-100">
                            @foreach ($rows as [$ext, $extClass, $name, $status, $statusClass])
                                <li class="flex items-center gap-3 px-4 py-3">
                                    <span class="inline-flex h-6 w-11 shrink-0 items-center justify-center rounded text-[10px] font-semibold {{ $extClass }}">{{ $ext }}</span>
                                    <span class="min-w-0 flex-1 truncate text-sm text-gray-800">{{ $name }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $statusClass }}">{{ $status }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="absolute -bottom-6 -left-4 hidden w-64 rounded-lg bg-white p-4 shadow-xl ring-1 ring-gray-200 sm:block">
                        <p class="text-xs font-semibold text-gray-900">SOP-04 v3 approved</p>
                        <p class="mt-1 text-xs text-gray-500">12 people asked to read &middot; 9 confirmed</p>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full w-3/4 rounded-full bg-green-500"></div></div>
                    </div>
                </div>
            </section>
        </div>

        <section class="mx-auto max-w-6xl px-6 py-16">
            <h2 class="text-center text-2xl font-bold tracking-tight text-gray-900">Built for controlled documents</h2>
            <div class="mt-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($features as [$title, $text, $icon, $color])
                    <div class="text-center">
                        <div class="mx-auto flex size-12 items-center justify-center rounded-xl ring-1 {{ $color }}">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" /></svg>
                        </div>
                        <h3 class="mt-4 font-semibold text-gray-900">{{ $title }}</h3>
                        <p class="mt-1 text-sm text-gray-500">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="border-t border-gray-100">
            <ol class="mx-auto flex max-w-3xl flex-wrap items-center justify-center gap-x-4 gap-y-3 px-6 py-10">
                @foreach ($steps as [$title, $color])
                    <li class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-full text-sm font-semibold text-white {{ $color }}">{{ $loop->iteration }}</span>
                        <span class="font-medium text-gray-900">{{ $title }}</span>
                        @unless ($loop->last)
                            <svg class="ml-1 size-5 text-gray-300" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.638L10.23 5.29a.75.75 0 111.04-1.08l5.5 5.25a.75.75 0 010 1.08l-5.5 5.25a.75.75 0 11-1.04-1.08l4.158-3.96H3.75A.75.75 0 013 10z" clip-rule="evenodd" /></svg>
                        @endunless
                    </li>
                @endforeach
            </ol>
        </section>

        <footer class="mx-auto flex max-w-6xl border-t border-gray-100 flex-col items-center justify-between gap-4 px-6 py-8 text-sm text-gray-500 sm:flex-row">
            <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-7 w-auto">
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
        </footer>
    </body>
</html>
