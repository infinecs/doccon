<div
    x-on:keydown.window="
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            paletteOpen = ! paletteOpen;
            if (paletteOpen) { $nextTick(() => $refs.paletteInput.focus()) } else { $wire.close() }
        } else if (event.key === 'Escape' && paletteOpen) {
            paletteOpen = false;
            $wire.close();
        }
    "
    x-effect="if (paletteOpen) { $nextTick(() => $refs.paletteInput && $refs.paletteInput.focus()) }"
>
    <div
        x-show="paletteOpen"
        x-cloak
        x-transition.opacity
        class="fixed inset-0 z-[60] flex items-start justify-center bg-gray-900/50 px-4 pt-24"
        @click.self="paletteOpen = false; $wire.close()"
    >
        <div class="w-full max-w-lg overflow-hidden rounded-lg bg-white shadow-2xl">
            <div class="flex items-center gap-2 border-b border-gray-100 px-4 py-3">
                <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
                <input
                    x-ref="paletteInput"
                    wire:model.live.debounce.150ms="query"
                    type="text"
                    placeholder="Search pages, folders, and documents&hellip;"
                    class="block w-full border-0 p-0 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-0"
                >
                <kbd class="hidden shrink-0 rounded border border-gray-200 px-1.5 py-0.5 text-xs text-gray-400 sm:inline-block">Esc</kbd>
            </div>

            <div class="max-h-96 overflow-y-auto py-2">
                @if (trim($query) === '')
                    <p class="px-4 py-6 text-center text-sm text-gray-400">Start typing to search&hellip;</p>
                @elseif (! $this->hasResults)
                    <p class="px-4 py-6 text-center text-sm text-gray-400">No matches for &ldquo;{{ $query }}&rdquo;</p>
                @else
                    @if ($this->matchingPages->isNotEmpty())
                        <p class="px-4 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-gray-400">Pages</p>
                        @foreach ($this->matchingPages as $page)
                            <a href="{{ route($page['route']) }}" wire:navigate @click="paletteOpen = false; $wire.close()" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <svg class="size-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" /></svg>
                                {{ $page['label'] }}
                            </a>
                        @endforeach
                    @endif

                    @if ($this->matchingFolders->isNotEmpty())
                        <p class="px-4 pb-1 pt-3 text-xs font-semibold uppercase tracking-wide text-gray-400">Folders</p>
                        @foreach ($this->matchingFolders as $folder)
                            <a href="{{ route('drive.index', ['folder' => $folder->id]) }}" wire:navigate @click="paletteOpen = false; $wire.close()" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <svg class="size-4 shrink-0 text-primary-500" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                <span class="truncate">{{ $folder->name }}</span>
                            </a>
                        @endforeach
                    @endif

                    @if ($this->matchingDocuments->isNotEmpty())
                        <p class="px-4 pb-1 pt-3 text-xs font-semibold uppercase tracking-wide text-gray-400">Documents</p>
                        @foreach ($this->matchingDocuments as $document)
                            <a href="{{ route('drive.index', ['folder' => $document->folder_id]) }}" wire:navigate @click="paletteOpen = false; $wire.close()" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <svg class="size-4 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                <span class="min-w-0 flex-1 truncate">{{ $document->original_name }}</span>
                                <span class="shrink-0 truncate text-xs text-gray-400">{{ $document->folder?->name ?? 'Drive root' }}</span>
                            </a>
                        @endforeach
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>
