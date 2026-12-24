{{--
    The right-click menu for files and folders. There's one per page: the Drive page points
    "menu.item" at whichever item was clicked, using the data in Index::menuItems().
--}}
@php
    $colorSwatches = [
        'red' => 'bg-red-500', 'orange' => 'bg-orange-500', 'amber' => 'bg-amber-500',
        'green' => 'bg-green-500', 'teal' => 'bg-teal-500', 'blue' => 'bg-blue-500',
        'purple' => 'bg-purple-500', 'pink' => 'bg-pink-500', 'gray' => 'bg-gray-500',
    ];
@endphp

<div
    x-ref="menu"
    x-show="menu.open"
    x-transition:enter="transition ease-out duration-100"
    x-transition:enter-start="opacity-0 scale-95"
    x-transition:enter-end="opacity-100 scale-100"
    :style="{ left: menu.x + 'px', top: menu.y + 'px' }"
    :aria-label="menu.item.name"
    @click.outside="menu.open = false"
    @scroll.window="menu.open = false"
    @contextmenu.prevent
    @keydown.escape.stop="menu.open = false"
    @keydown.tab="menu.open = false"
    @keydown.down.prevent="moveMenuFocus(1)"
    @keydown.up.prevent="moveMenuFocus(-1)"
    @share-link-copied.window="shareLinkCopied($event.detail)"
    role="menu"
    tabindex="-1"
    class="menu-panel"
    style="display: none;"
>
    <div class="menu-header">
        <span
            x-show="isFile()"
            class="flex size-9 shrink-0 items-center justify-center rounded-lg text-[10px] font-bold uppercase"
            :class="{
                pdf: 'bg-red-50 text-red-700',
                doc: 'bg-blue-50 text-blue-700', docx: 'bg-blue-50 text-blue-700',
                xls: 'bg-green-50 text-green-700', xlsx: 'bg-green-50 text-green-700', csv: 'bg-green-50 text-green-700',
                ppt: 'bg-orange-50 text-orange-700', pptx: 'bg-orange-50 text-orange-700',
                png: 'bg-purple-50 text-purple-700', jpg: 'bg-purple-50 text-purple-700', jpeg: 'bg-purple-50 text-purple-700', gif: 'bg-purple-50 text-purple-700', webp: 'bg-purple-50 text-purple-700',
            }[menu.item.extension] || 'bg-gray-100 text-gray-600'"
            x-text="menu.item.extension && menu.item.extension.length <= 4 ? menu.item.extension : 'file'"
        ></span>
        {{-- Every folder color's text class is spelled out in the Drive page, so it's in the stylesheet. --}}
        <span x-show="! isFile()" class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-gray-50" :class="menu.item.color ? 'text-' + menu.item.color + '-500' : 'text-primary-600'">
            <svg class="size-6" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
        </span>
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-gray-900" :title="menu.item.name" x-text="menu.item.name"></p>
            <p class="truncate text-xs text-gray-500" x-text="menu.item.subtitle"></p>
        </div>
    </div>

    <div class="menu-tiles">
        <x-drive.menu-tile icon="open" x-show="! isFile()" @click="menuAction('openFolder', menu.item.id)">Open</x-drive.menu-tile>
        <x-drive.menu-tile icon="preview" x-show="menu.item.previewable" @click="menuAction('openPreview', menu.item.id)">Preview</x-drive.menu-tile>
        <x-drive.menu-tile icon="download" x-show="can('download')" @click="downloadMenuItem()">Download</x-drive.menu-tile>
        <button type="button" role="menuitem" class="menu-tile" :class="menu.copied && 'menu-tile-done'" @click="can('share') ? $wire.copyShareLink(menu.item.key) : linkCopied(menu.item.url)">
            <x-drive.menu-icon name="link" x-show="! menu.copied" />
            <x-drive.menu-icon name="check" x-show="menu.copied" />
            <span x-text="menu.copied ? 'Copied!' : 'Copy link'"></span>
        </button>
        <x-drive.menu-tile icon="share" title="Manage sharing" x-show="can('share')" @click="menuAction('openShareLinks', menu.item.key)">Share</x-drive.menu-tile>
    </div>

    <div class="menu-group" x-show="isFile()">
        <x-drive.menu-item icon="upload" x-show="can('addVersion')" @click="menuAction('openNewVersion', menu.item.id)">Add new version</x-drive.menu-item>
        <x-drive.menu-item icon="history" @click="menuAction('openVersionHistory', menu.item.id)">Version history</x-drive.menu-item>
        <x-drive.menu-item icon="check" x-show="can('completeReview')" @click="menuAction('openCompleteReview', menu.item.id)">Mark as reviewed</x-drive.menu-item>
        <x-drive.menu-item icon="resubmit" x-show="can('resubmit')" @click="menuAction('resubmitForReview', menu.item.id)">Resubmit for review</x-drive.menu-item>
    </div>

    <div class="menu-group" x-show="isFile()">
        <x-drive.menu-item icon="comments" @click="menuAction('openComments', menu.item.id)">
            Comments
            <x-slot:badge><span class="menu-badge" x-show="menu.item.comments > 0" x-text="menu.item.comments"></span></x-slot:badge>
        </x-drive.menu-item>
        <x-drive.menu-item icon="tag" x-show="can('tag')" @click="menuAction('openTagEditor', menu.item.id)">Edit tags</x-drive.menu-item>
        <x-drive.menu-item icon="receipts" x-show="can('organize')" @click="menuAction('openAccessHistory', menu.item.id)">Read receipts</x-drive.menu-item>
        <x-drive.menu-item icon="readers" x-show="can('requestReading')" @click="menuAction('openReaders', menu.item.id)">Ask people to read</x-drive.menu-item>
        <x-drive.menu-item icon="readers" x-show="menu.item.to_read" @click="menuAction('openToRead')">Confirm I've read this</x-drive.menu-item>
    </div>

    <div class="menu-group" x-show="! isFile()">
        <x-drive.menu-item icon="details" @click="menuAction('openFolderDetails', menu.item.id)">Folder details</x-drive.menu-item>
        <x-drive.menu-item icon="calendar" x-show="can('setReviewPeriod')" @click="menuAction('openReviewPeriod', menu.item.id)">Review dates</x-drive.menu-item>
        <x-drive.menu-item icon="access" x-show="can('manage')" @click="menuAction('openFolderSettings', menu.item.id)">Manage access</x-drive.menu-item>
    </div>

    <div class="menu-group">
        <x-drive.menu-item icon="star" ::class="menu.item.favorite && 'menu-item-starred'" @click="menuAction(isFile() ? 'toggleDocumentFavorite' : 'toggleFavorite', menu.item.id)"><span x-text="menu.item.favorite ? 'Remove from favorites' : 'Add to favorites'"></span></x-drive.menu-item>
        <x-drive.menu-item icon="pin" @click="menuAction(isFile() ? 'toggleDocumentPin' : 'togglePin', menu.item.id)"><span x-text="menu.item.pinned ? 'Unpin' : 'Pin to top'"></span></x-drive.menu-item>
    </div>

    <div class="menu-group">
        <x-drive.menu-item icon="details" x-show="can('editDetails')" @click="menuAction('openDocumentDetails', menu.item.id)">Code and title</x-drive.menu-item>
        <x-drive.menu-item icon="rename" x-show="can('organize')" @click="menuAction('startRename', menu.item.key)">Rename</x-drive.menu-item>
        <x-drive.menu-item icon="move" x-show="can('organize')" @click="menuAction('openMoveModal', menu.item.key)">Move to&hellip;</x-drive.menu-item>
        <x-drive.menu-item icon="copy" x-show="can('download')" @click="menuAction('openCopyModal', menu.item.key)">Copy to&hellip;</x-drive.menu-item>
        <x-drive.menu-item icon="duplicate" x-show="can('duplicate')" @click="menuAction(isFile() ? 'duplicateDocument' : 'duplicateFolder', menu.item.id)">Duplicate</x-drive.menu-item>
    </div>

    <div class="menu-group" x-show="! isFile() && can('organize')">
        <p class="px-2 pb-1.5 pt-1 text-xs font-medium text-gray-400">Folder color</p>
        <div class="flex items-center justify-between px-2 pb-1.5">
            <button
                type="button"
                @click="setMenuFolderColor(null)"
                title="No color"
                class="flex size-4.5 cursor-pointer items-center justify-center rounded-full border border-gray-300 bg-white"
                :class="! menu.item.color && 'ring-2 ring-offset-1 ring-gray-400'"
            >
                <svg class="size-3 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
            </button>
            @foreach ($colorSwatches as $colorName => $swatchClass)
                <button
                    type="button"
                    @click="setMenuFolderColor('{{ $colorName }}')"
                    title="{{ ucfirst($colorName) }}"
                    class="size-4.5 cursor-pointer rounded-full {{ $swatchClass }}"
                    :class="menu.item.color === '{{ $colorName }}' && 'ring-2 ring-offset-1 ring-gray-400'"
                ></button>
            @endforeach
        </div>
    </div>

    <div class="menu-group" x-show="can('delete') || can('makeObsolete')">
        <x-drive.menu-item icon="archive" x-show="can('makeObsolete')" @click="menuAction('openMakeObsolete', menu.item.id)">Make obsolete</x-drive.menu-item>
        <x-drive.menu-item
            icon="trash"
            danger
            x-show="can('delete')"
            @click="menu.open = false; $dispatch('confirm-modal', {
                title: isFile() ? 'Delete file?' : 'Delete folder?',
                message: isFile() ? 'Move this file to Trash? You can restore it later.' : 'Move this empty folder to Trash? You can restore it later.',
                confirmLabel: 'Delete',
                action: isFile() ? 'deleteDocument' : 'deleteFolder',
                params: [menu.item.id],
            })"
        >Delete</x-drive.menu-item>
    </div>
</div>
