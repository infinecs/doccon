@props(['folder'])

<div
    class="relative"
    x-data="{ open: false, copied: false }"
    @click.outside="open = false"
    @close.stop="open = false"
>
    <button
        type="button"
        @click="open = ! open"
        @contextmenu.prevent="open = true"
        {{ $attributes->merge(['class' => 'flex w-full items-center gap-3 text-left']) }}
    >
        {{ $slot }}
    </button>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="absolute right-0 z-50 mt-2 w-44 rounded-md shadow-lg"
        style="display: none;"
    >
        <div class="rounded-md bg-white py-1 ring-1 ring-black ring-opacity-5">
            <button type="button" @click="open = false" wire:click="openFolder({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                Open
            </button>
            @can('manage', $folder)
                <button type="button" @click="open = false" wire:click="openFolderSettings({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    Settings
                </button>
            @endcan
            <button
                type="button"
                @click.stop="
                    navigator.clipboard.writeText(@js(route('drive.index', ['folder' => $folder->id])));
                    copied = true;
                    setTimeout(() => { copied = false; open = false }, 1200);
                "
                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100"
            >
                <span x-show="! copied">Copy link</span>
                <span x-show="copied" x-cloak class="text-green-600">Copied!</span>
            </button>
            @can('delete', $folder)
                <button
                    type="button"
                    @click="open = false"
                    wire:click="deleteFolder({{ $folder->id }})"
                    wire:confirm="Delete this empty folder?"
                    class="block w-full px-4 py-2 text-start text-sm leading-5 text-red-600 hover:bg-gray-100"
                >
                    Delete
                </button>
            @endcan
        </div>
    </div>
</div>
