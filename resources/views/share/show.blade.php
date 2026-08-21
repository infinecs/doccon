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
        <div class="flex min-h-screen flex-col items-center bg-gray-100 px-4 py-10">
            <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-9 w-auto">

            <div class="mt-8 w-full overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200 sm:max-w-lg">
                @if ($link->document)
                    @php $document = $link->document; @endphp
                    <div class="p-6">
                        <div class="flex items-center gap-3">
                            <svg class="size-10 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                            <div class="min-w-0">
                                <p class="truncate font-medium text-gray-900">{{ $document->original_name }}</p>
                                <p class="text-sm text-gray-500">{{ number_format($document->size / 1024, 1) }} KB &middot; shared {{ $link->created_at->diffForHumans() }}</p>
                            </div>
                        </div>

                        <a
                            href="{{ route('share.download', $link->token) }}"
                            class="mt-6 flex w-full items-center justify-center gap-2 rounded-md bg-primary-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-600"
                        >
                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                            Download
                        </a>
                    </div>
                @elseif ($link->folder)
                    @php $documents = $link->folder->documents->where('status', \App\Models\Document::STATUS_APPROVED); @endphp
                    <div class="p-6">
                        <div class="flex items-center gap-3">
                            <svg class="size-10 shrink-0 text-primary-600" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                            <div class="min-w-0">
                                <p class="truncate font-medium text-gray-900">{{ $link->folder->name }}</p>
                                <p class="text-sm text-gray-500">{{ $documents->count() }} file(s) &middot; shared {{ $link->created_at->diffForHumans() }}</p>
                            </div>
                        </div>

                        <a
                            href="{{ route('share.download', $link->token) }}"
                            class="mt-6 flex w-full items-center justify-center gap-2 rounded-md bg-primary-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-600"
                        >
                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                            Download all (.zip)
                        </a>

                        @if ($documents->isNotEmpty())
                            <ul class="mt-6 divide-y divide-gray-100 border-t border-gray-100">
                                @foreach ($documents as $document)
                                    <li class="flex items-center gap-2 py-2.5 text-sm text-gray-700">
                                        <svg class="size-4 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <span class="truncate">{{ $document->original_name }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
            </div>

            <p class="mt-6 text-xs text-gray-400">Shared via {{ config('app.name') }}</p>
        </div>
    </body>
</html>
