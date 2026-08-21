@props(['folder', 'selected' => false, 'showCheckbox' => true, 'showDots' => true, 'isFavorite' => false, 'isPinned' => false])

@php $key = 'folder-'.$folder->id; @endphp

@php
    $colorSwatches = [
        'red' => 'bg-red-500', 'orange' => 'bg-orange-500', 'amber' => 'bg-amber-500',
        'green' => 'bg-green-500', 'teal' => 'bg-teal-500', 'blue' => 'bg-blue-500',
        'purple' => 'bg-purple-500', 'pink' => 'bg-pink-500', 'gray' => 'bg-gray-500',
    ];
@endphp

<div
    class="relative"
    x-data="{
        open: false,
        copied: false,
        useFixed: false,
        menuX: 0,
        menuY: 0,
        clickTimer: null,
        dragOver: false,
        handleClick(e) {
            if (e.detail >= 2) {
                clearTimeout(this.clickTimer);
                $wire.openFolder({{ $folder->id }});
                return;
            }
            this.clickTimer = setTimeout(() => {
                $wire.toggleSelected(@js($key));
            }, 220);
        },
        openMenu() {
            window.dispatchEvent(new CustomEvent('close-item-menus'));
            this.useFixed = false;
            this.open = true;
        },
        openAtCursor(e) {
            window.dispatchEvent(new CustomEvent('close-item-menus'));
            this.useFixed = true;
            this.menuX = e.clientX;
            this.menuY = e.clientY;
            this.open = true;
            this.$nextTick(() => {
                const el = this.$refs.menu;
                if (! el) return;
                const rect = el.getBoundingClientRect();
                this.menuX = Math.min(this.menuX, window.innerWidth - rect.width - 8);
                this.menuY = Math.min(this.menuY, window.innerHeight - rect.height - 8);
            });
        },
    }"
    data-item-menu
    draggable="true"
    @click.outside="open = false"
    @close-item-menus.window="open = false"
    @contextmenu.prevent="openAtCursor($event)"
    @dragstart="
        open = false;
        $event.dataTransfer.effectAllowed = 'move';
        const keys = ($wire.selected.includes(@js($key)) && $wire.selected.length > 1) ? $wire.selected : [@js($key)];
        $event.dataTransfer.setData('text/plain', JSON.stringify(keys));
    "
    @dragover.prevent="dragOver = true"
    @dragleave="dragOver = false"
    @drop.prevent="
        dragOver = false;
        let keys = [];
        try { keys = JSON.parse($event.dataTransfer.getData('text/plain')) } catch (e) {}
        keys = keys.filter(k => k !== @js($key));
        if (keys.length) { $wire.moveItemsToFolder(keys, {{ $folder->id }}); }
    "
    @share-link-copied.window="
        if ($event.detail.key === @js($key)) {
            copied = true;
            try { navigator.clipboard.writeText($event.detail.url) } catch (e) {}
            setTimeout(() => { copied = false; open = false }, 2000);
        }
    "
>
    @if ($showCheckbox)
        <button
            type="button"
            @click.stop
            wire:click="toggleSelected('{{ $key }}')"
            class="absolute left-2 top-2 z-10 flex size-5 items-center justify-center rounded border {{ $selected ? 'border-primary-600 bg-primary-600 opacity-100' : 'border-gray-300 bg-white opacity-0 group-hover:opacity-100' }}"
        >
            @if ($selected)
                <svg class="size-3.5 text-white" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
            @endif
        </button>
    @endif

    @if ($isPinned)
        <svg class="pointer-events-none absolute right-2 top-2 z-10 size-3.5 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 2a.75.75 0 01.75.75v1.5a5.5 5.5 0 014.75 5.45v1.906l1.28 2.559a.75.75 0 01-.671 1.085H4.89a.75.75 0 01-.671-1.085L5.5 11.606V9.7A5.5 5.5 0 0110.25 4.25v-1.5A.75.75 0 0110 2zM8.05 16a1.95 1.95 0 003.9 0h-3.9z" clip-rule="evenodd" /></svg>
    @endif

    <div
        @click="handleClick($event)"
        :class="dragOver ? 'ring-2 ring-primary-500 ring-inset rounded-md bg-primary-50' : ''"
        {{ $attributes->merge(['class' => 'flex w-full cursor-pointer items-center gap-3 text-left']) }}
    >
        {{ $slot }}

        @if ($isFavorite)
            <svg class="size-4 shrink-0 text-amber-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354l-4.627 2.826c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd" /></svg>
        @endif

        @if ($showDots)
            <button type="button" @click.stop="openMenu()" class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 5.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 11.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 17.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z" /></svg>
            </button>
        @endif
    </div>

    <div
        x-ref="menu"
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        :class="useFixed ? 'fixed' : 'absolute right-0 mt-2'"
        :style="useFixed ? ('left:' + menuX + 'px;top:' + menuY + 'px;') : ''"
        class="z-50 w-56 rounded-md shadow-lg"
        style="display: none;"
    >
        <div class="max-h-[70vh] overflow-y-auto rounded-md bg-white py-1 ring-1 ring-black ring-opacity-5">
            <button type="button" @click="open = false" wire:click="openFolder({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                Open
            </button>
            <button type="button" @click="open = false" wire:click="openFolderDetails({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                Folder details
            </button>
            @can('manage', $folder)
                <button type="button" @click="open = false" wire:click="openFolderSettings({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    Manage access
                </button>
            @endcan
            @can('share', $folder)
                <button type="button" @click.stop="$wire.copyShareLink(@js($key))" class="flex w-full items-center justify-between px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    <span>
                        <span x-show="! copied">Copy link</span>
                        <span x-show="copied" x-cloak class="text-green-600">Copied!</span>
                    </span>
                    <span
                        x-show="copied"
                        x-cloak
                        @click.stop="open = false; $wire.openShareLinks(@js($key))"
                        class="text-xs font-medium text-primary-700 hover:text-primary-900 hover:underline"
                    >Manage</span>
                </button>
            @else
                <button
                    type="button"
                    @click.stop="
                        copied = true;
                        try { navigator.clipboard.writeText(@js(route('drive.index', ['folder' => $folder->id]))) } catch (e) {}
                        setTimeout(() => { copied = false; open = false }, 1200);
                    "
                    class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100"
                >
                    <span x-show="! copied">Copy link</span>
                    <span x-show="copied" x-cloak class="text-green-600">Copied!</span>
                </button>
            @endcan

            <div class="my-1 border-t border-gray-100"></div>

            <button type="button" @click="open = false" wire:click="toggleFavorite({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                {{ $isFavorite ? 'Remove from favorites' : 'Add to favorites' }}
            </button>
            <button type="button" @click="open = false" wire:click="togglePin({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                {{ $isPinned ? 'Unpin' : 'Pin to top' }}
            </button>
            <button type="button" @click="open = false" wire:click="downloadFolder({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                Download (.zip)
            </button>

            <div class="my-1 border-t border-gray-100"></div>

            @can('organize', $folder)
                <button type="button" @click="open = false" wire:click="startRename('{{ $key }}')" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    Rename
                </button>
                <button type="button" @click="open = false" wire:click="openMoveModal('{{ $key }}')" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    Move to&hellip;
                </button>
            @endcan
            <button type="button" @click="open = false" wire:click="openCopyModal('{{ $key }}')" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                Copy to&hellip;
            </button>
            @can('organize', $folder)
                <button type="button" @click="open = false" wire:click="duplicateFolder({{ $folder->id }})" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100">
                    Duplicate
                </button>
            @endcan

            @can('organize', $folder)
                <div class="my-1 border-t border-gray-100"></div>
                <p class="px-4 pb-1 pt-1 text-xs font-medium text-gray-400">Folder color</p>
                <div class="flex flex-wrap items-center gap-1.5 px-4 pb-2">
                    <button
                        type="button"
                        wire:click="setFolderColor({{ $folder->id }}, null)"
                        title="No color"
                        class="flex size-5 items-center justify-center rounded-full border border-gray-300 bg-white {{ $folder->color === null ? 'ring-2 ring-offset-1 ring-gray-400' : '' }}"
                    >
                        <svg class="size-3 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                    </button>
                    @foreach ($colorSwatches as $colorName => $swatchClass)
                        <button
                            type="button"
                            wire:click="setFolderColor({{ $folder->id }}, '{{ $colorName }}')"
                            title="{{ ucfirst($colorName) }}"
                            class="size-5 rounded-full {{ $swatchClass }} {{ $folder->color === $colorName ? 'ring-2 ring-offset-1 ring-gray-400' : '' }}"
                        ></button>
                    @endforeach
                </div>
            @endcan

            @can('delete', $folder)
                <div class="my-1 border-t border-gray-100"></div>
                <button
                    type="button"
                    @click="open = false; $dispatch('confirm-modal', {
                        title: 'Delete folder?',
                        message: 'Move this empty folder to Trash? You can restore it later.',
                        confirmLabel: 'Delete',
                        action: 'deleteFolder',
                        params: [{{ $folder->id }}],
                    })"
                    class="block w-full px-4 py-2 text-start text-sm leading-5 text-red-600 hover:bg-gray-100"
                >
                    Delete
                </button>
            @endcan
        </div>
    </div>
</div>
