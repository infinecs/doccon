<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $folder->name }} &ndash; {{ config('app.name', 'Laravel') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased">
        @php
            $isRoot = $folder->id === $link->folder->id;
            $folderUrl = fn ($target) => route('share.show', $target->id === $link->folder->id ? [$link->token] : [$link->token, 'folder' => $target->id]);
        @endphp

        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="h-8 w-auto">
                <a
                    href="{{ route('share.download', $isRoot ? [$link->token] : [$link->token, 'folder' => $folder->id]) }}"
                    class="inline-flex items-center gap-2 rounded-md bg-primary-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-primary-600"
                >
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                    {{ $isRoot ? 'Download all' : 'Download folder' }}
                </a>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
            <nav aria-label="Folder path" class="flex min-w-0 flex-wrap items-center gap-1 text-lg">
                @foreach ($trail as $step)
                    @if (! $loop->first)
                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 011.06 0l4.25 4.25a.75.75 0 010 1.06l-4.25 4.25a.75.75 0 01-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 010-1.06z" clip-rule="evenodd" /></svg>
                    @endif
                    @if ($loop->last)
                        <h1 class="truncate rounded-md px-2 py-1 font-medium text-gray-900">{{ $step->name }}</h1>
                    @else
                        <a href="{{ $folderUrl($step) }}" class="truncate rounded-md px-2 py-1 text-gray-600 hover:bg-gray-200/60 hover:text-gray-900">{{ $step->name }}</a>
                    @endif
                @endforeach
            </nav>
            <p class="mt-1 px-2 text-sm text-gray-500">
                Shared{{ $link->creator ? ' by '.$link->creator->name : '' }} {{ $link->created_at->diffForHumans() }}
                @if ($link->expires_at)
                    &middot; link expires {{ $link->expires_at->diffForHumans() }}
                @endif
            </p>

            <div class="mt-4 overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                @if ($folders->isEmpty() && $documents->isEmpty())
                    <div class="px-6 py-16 text-center">
                        <svg class="mx-auto size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                        <p class="mt-3 text-sm font-medium text-gray-900">This folder is empty</p>
                    </div>
                @else
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Name</th>
                                <th scope="col" class="hidden px-4 py-2.5 text-left text-xs font-medium uppercase tracking-wide text-gray-500 sm:table-cell">Modified</th>
                                <th scope="col" class="hidden px-4 py-2.5 text-left text-xs font-medium uppercase tracking-wide text-gray-500 sm:table-cell">Size</th>
                                <th scope="col" class="w-12 px-4 py-2.5"><span class="sr-only">Download</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($folders as $child)
                                <tr class="group hover:bg-gray-50">
                                    <td class="max-w-0 px-4 py-2.5">
                                        <a href="{{ $folderUrl($child) }}" class="flex min-w-0 items-center gap-3 text-sm font-medium text-gray-900">
                                            <svg class="h-6 w-11 shrink-0 text-primary-600" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                            <span class="truncate group-hover:underline">{{ $child->name }}</span>
                                        </a>
                                    </td>
                                    <td class="hidden whitespace-nowrap px-4 py-2.5 text-sm text-gray-500 sm:table-cell">{{ $child->updated_at->format('M j, Y') }}</td>
                                    <td class="hidden whitespace-nowrap px-4 py-2.5 text-sm text-gray-500 sm:table-cell">{{ $child->documents_count }} {{ \Illuminate\Support\Str::plural('file', $child->documents_count) }}</td>
                                    <td class="px-4 py-2.5 text-right">
                                        <a href="{{ route('share.download', [$link->token, 'folder' => $child->id]) }}" title="Download folder" class="inline-flex rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700">
                                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                                            <span class="sr-only">Download {{ $child->name }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                            @foreach ($documents as $document)
                                @php
                                    $extension = strtoupper(pathinfo($document->original_name, PATHINFO_EXTENSION));
                                    $viewable = in_array($document->previewKind(), ['pdf', 'text'], true)
                                        || ($document->previewKind() === 'image' && $document->mime_type !== 'image/svg+xml');
                                @endphp
                                <tr class="group hover:bg-gray-50">
                                    <td class="max-w-0 px-4 py-2.5">
                                        <a
                                            href="{{ $viewable ? route('share.files.view', [$link->token, $document->id]) : route('share.files.download', [$link->token, $document->id]) }}"
                                            @if ($viewable) target="_blank" rel="noopener" @endif
                                            class="flex min-w-0 items-center gap-3 text-sm text-gray-900"
                                        >
                                            <span @class([
                                                'inline-flex h-6 w-11 shrink-0 items-center justify-center rounded text-[10px] font-semibold',
                                                'bg-red-50 text-red-700' => $extension === 'PDF',
                                                'bg-blue-50 text-blue-700' => in_array($extension, ['DOC', 'DOCX'], true),
                                                'bg-green-50 text-green-700' => in_array($extension, ['XLS', 'XLSX', 'CSV'], true),
                                                'bg-orange-50 text-orange-700' => in_array($extension, ['PPT', 'PPTX'], true),
                                                'bg-gray-100 text-gray-600' => ! in_array($extension, ['PDF', 'DOC', 'DOCX', 'XLS', 'XLSX', 'CSV', 'PPT', 'PPTX'], true),
                                            ])>{{ \Illuminate\Support\Str::limit($extension ?: 'FILE', 4, '') }}</span>
                                            <span class="truncate group-hover:underline">{{ $document->original_name }}</span>
                                        </a>
                                    </td>
                                    <td class="hidden whitespace-nowrap px-4 py-2.5 text-sm text-gray-500 sm:table-cell">{{ $document->updated_at->format('M j, Y') }}</td>
                                    <td class="hidden whitespace-nowrap px-4 py-2.5 text-sm text-gray-500 sm:table-cell">{{ $document->size >= 1048576 ? number_format($document->size / 1048576, 1).' MB' : number_format($document->size / 1024, 1).' KB' }}</td>
                                    <td class="px-4 py-2.5 text-right">
                                        <a href="{{ route('share.files.download', [$link->token, $document->id]) }}" title="Download" class="inline-flex rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700">
                                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                                            <span class="sr-only">Download {{ $document->original_name }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <p class="mt-6 text-center text-xs text-gray-400">Shared via {{ config('app.name') }}</p>
        </main>
    </body>
</html>
