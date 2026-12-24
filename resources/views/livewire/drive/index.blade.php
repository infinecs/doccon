<div class="py-8">
    <div
        id="drive-dropzone"
        class="relative max-w-7xl mx-auto sm:px-6 lg:px-8"
        x-data="{
            view: localStorage.getItem('drive-view') || 'list',
            dragging: false,
            dragCounter: 0,
            canContribute: false,
            {{-- Selection lives in the browser so it responds instantly; Livewire sends it along with the next action. --}}
            isSelected(key) {
                return $wire.selected.includes(key);
            },
            toggleSelected(key) {
                $wire.selected = this.isSelected(key)
                    ? $wire.selected.filter(k => k !== key)
                    : [...$wire.selected, key];
            },

            {{-- Clicking, dragging and the menu, shared by every file and folder on the page. --}}
            menu: { open: false, copied: false, x: 0, y: 0, item: { can: [] } },
            selectedBefore: null,
            dropTarget: null,
            openedAt: 0,
            newFolderSent: false,
            uploadSent: false,
            uploadError: false,
            uploading: false,
            uploadProgress: 0,
            findItem(key) {
                return JSON.parse(this.$refs.items.dataset.items)[key];
            },
            clickItem(event, key) {
                if (this.justOpened() || event.target.closest('a, button, input')) return;
                if (event.detail < 2) {
                    this.selectedBefore = [...$wire.selected];
                    this.toggleSelected(key);
                    return;
                }
                // The first click of a double-click already selected the item, so undo that before opening.
                if (this.selectedBefore) $wire.selected = this.selectedBefore;
                this.selectedBefore = null;
                this.openItem(key);
            },
            openItem(key) {
                if (this.justOpened()) return;
                this.openedAt = Date.now();
                const item = this.findItem(key);
                if (item.type === 'folder') {
                    $wire.openFolder(item.id);
                } else if (item.previewable || ! item.can.includes('download')) {
                    $wire.openPreview(item.id);
                } else {
                    window.location.href = item.url;
                }
            },
            justOpened() {
                // Double-clicking a name must not also click whatever the new folder shows in its place.
                return Date.now() - this.openedAt < 500;
            },
            openNewFolder() {
                this.newFolderSent = false;
                $wire.newFolderName = '';
                $wire.showNewFolderModal = true;
                // x-show reveals the window a moment later, and a hidden field can't be focused.
                const field = document.getElementById('newFolderName');
                const focus = () => field.offsetParent ? field.focus() : $wire.showNewFolderModal && requestAnimationFrame(focus);
                focus();
            },
            openUpload() {
                this.uploadSent = false;
                this.uploadError = false;
                this.$refs.uploadInput.value = '';
                if ($wire.uploads.length) $wire.uploads = [];
                $wire.showUploadModal = true;
            },
            closeUpload() {
                // Before 0% or after 100% there is no transfer left to stop, only Livewire's own requests.
                if (this.uploading && this.uploadProgress > 0 && this.uploadProgress < 100) $wire.cancelUpload('uploads');
                this.uploadError = false;
                $wire.showUploadModal = false;
            },
            startUpload() {
                this.uploading = true;
                this.uploadProgress = 0;
                this.uploadError = false;
            },
            dropFiles(files) {
                this.startUpload();
                $wire.uploadMultiple(
                    'uploads',
                    files,
                    () => { this.uploading = false; $wire.uploadFiles() },
                    () => { this.uploading = false; this.uploadError = true },
                    (event) => this.uploadProgress = event.detail.progress,
                    () => this.uploading = false,
                );
            },
            dragItem(event, key) {
                this.menu.open = false;
                event.dataTransfer.effectAllowed = 'move';
                const keys = this.isSelected(key) && $wire.selected.length > 1 ? $wire.selected : [key];
                event.dataTransfer.setData('text/plain', JSON.stringify(keys));
            },
            dropOnFolder(event, key) {
                this.dropTarget = null;
                let keys = [];
                try { keys = JSON.parse(event.dataTransfer.getData('text/plain')) } catch (e) {}
                keys = keys.filter(k => k !== key);
                if (keys.length) $wire.moveItemsToFolder(keys, this.findItem(key).id);
            },
            isFile() {
                return this.menu.item.type === 'document';
            },
            can(ability) {
                return this.menu.item.can.includes(ability);
            },
            hasMenuOpen(key) {
                return this.menu.open && this.menu.item.key === key;
            },
            openMenuBelow(key, button) {
                const rect = button.getBoundingClientRect();
                this.openMenuAt(key, rect.left, rect.bottom + 4);
            },
            openMenuAt(key, x, y) {
                this.menu = { open: true, copied: false, x, y, item: this.findItem(key) };
                this.$nextTick(() => {
                    const el = this.$refs.menu;
                    this.menu.x = Math.max(8, Math.min(x, window.innerWidth - el.offsetWidth - 8));
                    this.menu.y = Math.max(8, Math.min(y, window.innerHeight - el.offsetHeight - 8));
                    el.focus({ preventScroll: true });
                });
            },
            moveMenuFocus(step) {
                const items = [...this.$refs.menu.querySelectorAll('[role=menuitem]')].filter(el => el.offsetParent);
                const current = items.indexOf(document.activeElement);
                items.at(current === -1 && step < 0 ? -1 : (current + step) % items.length).focus();
            },
            menuAction(method, argument) {
                this.menu.open = false;
                $wire.call(method, argument);
            },
            downloadMenuItem() {
                this.menu.open = false;
                if (this.isFile()) {
                    window.location.href = this.menu.item.url;
                } else {
                    $wire.downloadFolder(this.menu.item.id);
                }
            },
            setMenuFolderColor(color) {
                this.menu.item.color = color;
                $wire.setFolderColor(this.menu.item.id, color);
            },
            linkCopied(url) {
                try { navigator.clipboard.writeText(url) } catch (e) {}
                const menu = this.menu;
                menu.copied = true;
                setTimeout(() => { menu.copied = false; menu.open = false }, 1200);
            },
            shareLinkCopied(link) {
                this.linkCopied(link.url);
                if (link.created) this.menu.open = false;
            },
        }"
        x-effect="localStorage.setItem('drive-view', view)"
        @dragenter.prevent="if ($event.dataTransfer.types.includes('Files')) { dragCounter++; dragging = true }"
        @dragleave.prevent="if (dragging) { dragCounter--; if (dragCounter <= 0) { dragging = false; dragCounter = 0 } }"
        @dragover.prevent
        @drop.prevent="
            dragging = false; dragCounter = 0;
            if (canContribute && ! uploading && $event.dataTransfer.files.length) dropFiles($event.dataTransfer.files);
        "
    >
        {{-- Kept out of x-data: if that changed between folders, Alpine would start a second copy of everything in it. --}}
        <span hidden wire:key="can-contribute-{{ (int) $this->canUploadHere }}" x-init="canContribute = @js($this->canUploadHere)"></span>

        <div
            x-show="dragging"
            x-cloak
            class="pointer-events-none absolute inset-0 z-40 mx-4 flex items-center justify-center rounded-lg border-2 border-dashed sm:mx-6 lg:mx-8"
            :class="canContribute ? 'border-primary-500 bg-primary-50/90' : 'border-gray-300 bg-gray-50/90'"
        >
            <p class="text-sm font-medium" :class="canContribute ? 'text-primary-700' : 'text-gray-500'" x-text="canContribute ? 'Drop files to upload' : 'You only have view access to this folder'"></p>
        </div>

    <x-drive.menu-icons />
    <div x-ref="items" data-items="{{ json_encode($this->menuItems) }}" hidden></div>
    <x-drive.item-menu />

    <h1 class="text-xl font-semibold text-gray-900">Drive</h1>

    <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <nav class="flex flex-wrap items-center gap-1 text-sm">
            <button type="button" wire:click="openFolder(null)" class="font-medium text-primary-700 hover:text-primary-900 hover:underline">
                Drive
            </button>
            @foreach ($this->breadcrumbs as $crumb)
                <span class="text-gray-400">/</span>
                <button type="button" wire:click="openFolder({{ $crumb->id }})" class="font-medium text-primary-700 hover:text-primary-900 hover:underline">
                    {{ $crumb->name }}
                </button>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <div class="relative">
                <svg class="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search Drive&hellip;"
                    class="w-40 rounded-md border-gray-300 py-2 pl-8 pr-7 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:w-56 [&::-webkit-search-cancel-button]:hidden"
                >
                @if ($this->isSearching)
                    <button type="button" wire:click="clearSearch" class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                    </button>
                @endif
            </div>
            @if ($this->allTags->isNotEmpty())
                <select wire:model.live="tagFilter" class="rounded-md border-gray-300 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <option value="">All tags</option>
                    @foreach ($this->allTags as $tag)
                        <option value="{{ $tag->id }}">{{ $tag->name }}</option>
                    @endforeach
                </select>
            @endif
            <div class="relative" x-data="{ sortOpen: false }" @click.outside="sortOpen = false">
                <button type="button" @click="sortOpen = ! sortOpen" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M2.24 6.8a.75.75 0 001.06.04L6 4.703V16.75a.75.75 0 001.5 0V4.703l2.7 2.137a.75.75 0 101.06-1.08l-4-3.17a.75.75 0 00-.98 0l-4 3.17a.75.75 0 00-.04 1.04zm14.52 6.4a.75.75 0 00-1.06-.04L13 15.297V3.25a.75.75 0 00-1.5 0v12.047l-2.7-2.137a.75.75 0 10-1.06 1.08l4 3.17a.75.75 0 00.98 0l4-3.17a.75.75 0 00.04-1.04z" clip-rule="evenodd" /></svg>
                    Sort
                </button>
                <div
                    x-show="sortOpen"
                    x-transition
                    x-cloak
                    class="absolute right-0 z-30 mt-2 w-40 rounded-md bg-white py-1 shadow-lg ring-1 ring-black ring-opacity-5"
                >
                    @foreach (['name' => 'Name', 'date' => 'Modified', 'size' => 'Size'] as $field => $label)
                        <button
                            type="button"
                            wire:click="sortByField('{{ $field }}')"
                            @click="sortOpen = false"
                            class="flex w-full items-center justify-between px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100"
                        >
                            {{ $label }}
                            @if ($sortBy === $field)
                                <svg class="size-3.5 text-gray-400" viewBox="0 0 20 20" fill="currentColor">
                                    @if ($sortDirection === 'asc')
                                        <path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v10.638l3.96-4.158a.75.75 0 111.08 1.04l-5.25 5.5a.75.75 0 01-1.08 0l-5.25-5.5a.75.75 0 111.08-1.04l3.96 4.158V3.75A.75.75 0 0110 3z" clip-rule="evenodd" transform="rotate(180 10 10)" />
                                    @else
                                        <path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v10.638l3.96-4.158a.75.75 0 111.08 1.04l-5.25 5.5a.75.75 0 01-1.08 0l-5.25-5.5a.75.75 0 111.08-1.04l3.96 4.158V3.75A.75.75 0 0110 3z" clip-rule="evenodd" />
                                    @endif
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
            <div class="inline-flex overflow-hidden rounded-md ring-1 ring-gray-300">
                <button
                    type="button"
                    @click="view = 'grid'"
                    :class="view === 'grid' ? 'bg-primary-50 text-primary-700' : 'bg-white text-gray-400 hover:bg-gray-50'"
                    title="Grid view"
                    class="p-2"
                >
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M4 4a1 1 0 011-1h3a1 1 0 011 1v3a1 1 0 01-1 1H5a1 1 0 01-1-1V4zM11 4a1 1 0 011-1h3a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1V4zM4 12a1 1 0 011-1h3a1 1 0 011 1v3a1 1 0 01-1 1H5a1 1 0 01-1-1v-3zM11 12a1 1 0 011-1h3a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-3z" /></svg>
                </button>
                <button
                    type="button"
                    @click="view = 'list'"
                    :class="view === 'list' ? 'bg-primary-50 text-primary-700' : 'bg-white text-gray-400 hover:bg-gray-50'"
                    title="List view"
                    class="border-l border-gray-300 p-2"
                >
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 5.75A.75.75 0 013.75 5h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 5.75zM3 10a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75A.75.75 0 013 10zm0 4.25a.75.75 0 01.75-.75h12.5a.75.75 0 010 1.5H3.75a.75.75 0 01-.75-.75z" clip-rule="evenodd" /></svg>
                </button>
            </div>
            @if ($this->canCreateFolderHere)
                <button type="button" @click="openNewFolder()" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
                    New Folder
                </button>
            @endif
            @if ($this->canUploadHere)
                <button type="button" @click="openUpload()" title="PDF only, up to 50MB" class="inline-flex items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v8.69l2.72-2.72a.75.75 0 1 1 1.06 1.06l-4 4a.75.75 0 0 1-1.06 0l-4-4a.75.75 0 0 1 1.06-1.06l2.72 2.72V3.75A.75.75 0 0 1 10 3ZM4 15a.75.75 0 0 1 .75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 0 0 .75-.75v-1.5a.75.75 0 0 1 1.5 0v1.5A2.25 2.25 0 0 1 14.5 19.5h-9A2.25 2.25 0 0 1 3.25 17.25v-1.5A.75.75 0 0 1 4 15Z" clip-rule="evenodd" /></svg>
                    Upload
                </button>
            @endif
        </div>
    </div>

    @error('folder')
        <p class="mt-3 text-sm text-red-600">{{ $message }}</p>
    @enderror

    {{-- For files dropped on the page. The upload window shows its own. --}}
    @if (! $showUploadModal && $errors->has('uploads.*'))
        <ul class="mt-3 space-y-1 text-sm text-red-600">
            @foreach ($errors->get('uploads.*') as $messages)
                <li>{{ $messages[0] }}</li>
            @endforeach
        </ul>
    @endif

    @if ($folderId === null && $this->foldersWithoutTeamCount > 0)
        <div class="mt-4 flex items-center justify-between gap-3 rounded-md bg-amber-50 px-4 py-2.5 ring-1 ring-inset ring-amber-200">
            <p class="text-sm text-amber-800">
                {{ $this->foldersWithoutTeamCount === 1 ? '1 folder has no team' : $this->foldersWithoutTeamCount.' folders have no team' }}, so only admins can add or approve files there.
            </p>
            <a href="{{ route('admin.dashboard') }}#no-team" class="shrink-0 text-sm font-medium text-amber-900 underline hover:text-amber-950">Choose teams</a>
        </div>
    @endif

    @if ($this->documentsToRead->isNotEmpty())
        <div class="mt-4 flex items-center justify-between gap-3 rounded-md bg-amber-50 px-4 py-2.5 ring-1 ring-inset ring-amber-200">
            <p class="text-sm text-amber-800">
                You've been asked to read {{ $this->documentsToRead->count() === 1 ? '1 file and confirm it' : $this->documentsToRead->count().' files and confirm them' }}.
            </p>
            <button type="button" wire:click="openToRead" class="shrink-0 text-sm font-medium text-amber-900 underline hover:text-amber-950">Show</button>
        </div>
    @endif

    @if (count($uploadWarnings) > 0)
        <div class="mt-3 rounded-md bg-amber-50 p-3 ring-1 ring-inset ring-amber-200">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-2">
                    <svg class="mt-0.5 size-4 shrink-0 text-amber-500" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6Zm0 8a1 1 0 100-2 1 1 0 000 2Z" clip-rule="evenodd" /></svg>
                    <ul class="space-y-1 text-sm text-amber-800">
                        @foreach ($uploadWarnings as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
                <button type="button" wire:click="dismissUploadWarnings" class="shrink-0 text-amber-500 hover:text-amber-700">
                    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                </button>
            </div>
        </div>
    @endif

    @if ($this->isSearching)
        <div class="mt-3 flex flex-wrap items-center gap-3 rounded-md bg-white p-3 ring-1 ring-gray-200">
            <select wire:model.live="fileTypeFilter" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All file types</option>
                <option value="pdf">PDF</option>
                <option value="image">Image</option>
                <option value="docx">Word (.docx)</option>
                <option value="text">Text</option>
            </select>
            <div class="flex items-center gap-1.5 text-sm text-gray-500">
                <span>Uploaded</span>
                <input type="date" wire:model.live="uploadedAfter" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <span>to</span>
                <input type="date" wire:model.live="uploadedBefore" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
            </div>
            <div class="flex items-center gap-1.5 text-sm text-gray-500">
                <span>Size (KB)</span>
                <input type="number" min="0" wire:model.live.debounce.500ms="minSizeKb" placeholder="Min" class="w-20 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <span>to</span>
                <input type="number" min="0" wire:model.live.debounce.500ms="maxSizeKb" placeholder="Max" class="w-20 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
            </div>
            @if ($this->isFilteringSearch)
                <button type="button" wire:click="$set('fileTypeFilter', ''); $set('uploadedAfter', ''); $set('uploadedBefore', ''); $set('minSizeKb', ''); $set('maxSizeKb', '')" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                    Clear filters
                </button>
            @endif
        </div>
    @endif

    @php
        $folderColorClasses = [
            'red' => 'text-red-500', 'orange' => 'text-orange-500', 'amber' => 'text-amber-500',
            'green' => 'text-green-500', 'teal' => 'text-teal-500', 'blue' => 'text-blue-500',
            'purple' => 'text-purple-500', 'pink' => 'text-pink-500', 'gray' => 'text-gray-500',
        ];
        $tagColorClasses = [
            'red' => 'bg-red-50 text-red-700 ring-red-200', 'orange' => 'bg-orange-50 text-orange-700 ring-orange-200',
            'amber' => 'bg-amber-50 text-amber-700 ring-amber-200', 'green' => 'bg-green-50 text-green-700 ring-green-200',
            'teal' => 'bg-teal-50 text-teal-700 ring-teal-200', 'blue' => 'bg-blue-50 text-blue-700 ring-blue-200',
            'purple' => 'bg-purple-50 text-purple-700 ring-purple-200', 'pink' => 'bg-pink-50 text-pink-700 ring-pink-200',
            'gray' => 'bg-gray-100 text-gray-600 ring-gray-200',
        ];
    @endphp

    {{-- Always rendered so its space is reserved and selecting an item doesn't push the list down. --}}
    <div
        class="mt-4 flex items-center justify-between rounded-md bg-primary-50 px-4 py-2 ring-1 ring-primary-200"
        style="visibility: hidden"
        :style="{ visibility: $wire.selected.length > 0 ? 'visible' : 'hidden' }"
    >
        <p class="text-sm font-medium text-primary-700"><span x-text="$wire.selected.length">0</span> selected</p>
        <div class="flex items-center gap-4">
            <button type="button" wire:click="bulkDownload" class="text-sm font-medium text-primary-700 hover:text-primary-900">
                Download
            </button>
            <button type="button" wire:click="openBulkTag" class="text-sm font-medium text-primary-700 hover:text-primary-900">
                Tag
            </button>
            <button
                type="button"
                @click="$dispatch('confirm-modal', {
                    title: 'Delete selected items?',
                    message: 'Move ' + $wire.selected.length + ' selected item(s) to Trash? You can restore them later.',
                    confirmLabel: 'Delete',
                    action: 'deleteSelected',
                    params: [],
                })"
                class="text-sm font-medium text-red-600 hover:text-red-800"
            >
                Delete
            </button>
            <button type="button" @click="$wire.selected = []" class="text-sm font-medium text-gray-600 hover:text-gray-800">Clear selection</button>
        </div>
    </div>

    @if ($this->items->isEmpty())
        <div class="mt-6 flex flex-col items-center justify-center rounded-lg bg-white px-6 py-16 text-center ring-1 ring-gray-200">
            @if ($this->isSearching)
                <svg class="size-12 text-gray-300" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
                <p class="mt-3 text-sm font-medium text-gray-900">No results for &ldquo;{{ trim($search) }}&rdquo;</p>
                <p class="text-sm text-gray-500">Try a different name or check your spelling.</p>
            @else
                <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                <p class="mt-3 text-sm font-medium text-gray-900">This folder is empty</p>
                @if ($this->canUploadHere)
                    <p class="text-sm text-gray-500">Upload a file, or drag and drop files here.</p>
                @elseif ($this->canCreateFolderHere)
                    <p class="text-sm text-gray-500">Create a folder for your team, then upload files into it.</p>
                @else
                    <p class="text-sm text-gray-500">You have view-only access to this folder.</p>
                @endif
            @endif
        </div>
    @else
        {{-- Grid --}}
        <div x-show="view === 'grid'" x-cloak wire:loading.class.delay.shortest="opacity-50" wire:target="openFolder" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($this->items as $item)
                @php $folder = $item['type'] === 'folder' ? $item['model'] : null; @endphp
                @php $document = $item['type'] === 'document' ? $item['model'] : null; @endphp
                <div
                    wire:key="grid-{{ $item['key'] }}"
                    @click="clickItem($event, '{{ $item['key'] }}')"
                    @contextmenu.prevent="openMenuAt('{{ $item['key'] }}', $event.clientX, $event.clientY)"
                    class="group relative cursor-pointer select-none rounded-lg bg-white p-4 ring-1"
                    :class="isSelected(@js($item['key'])) ? 'bg-primary-50 ring-2 ring-primary-500' : 'ring-gray-200 hover:ring-primary-300'"
                >
                    @if ($folder)
                        <x-drive.item :item="$item">
                            <svg class="size-8 shrink-0 {{ $folderColorClasses[$folder->color] ?? 'text-primary-600' }}" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1">
                                    <x-drive.item-name :item="$item" class="font-medium" />
                                    @if ($folder->isRestricted())
                                        <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" /></svg>
                                    @endif
                                </span>
                                <span class="block text-xs text-gray-500">{{ $folder->children_count }} folders &middot; {{ $folder->documents_count }} files</span>
                                @if ($item['location'])
                                    <span class="mt-0.5 flex items-center gap-1 text-xs text-gray-400">
                                        <svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                        {{ $item['location'] }}
                                    </span>
                                @endif
                            </span>
                        </x-drive.item>
                    @else
                        <x-drive.item :item="$item">
                            <svg class="size-8 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                            <span class="min-w-0 flex-1">
                                <span class="flex"><x-drive.item-name :item="$item" :previewable="$document->isPreviewable()" class="font-medium" /></span>
                                <span class="mt-1 block">
                                    <x-drive.document-status :document="$document" :to-read="$this->menuItems[$item['key']]['to_read']" />
                                </span>
                                @if ($item['location'])
                                    <span class="mt-0.5 flex items-center gap-1 text-xs text-gray-400">
                                        <svg class="size-3 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                        {{ $item['location'] }}
                                    </span>
                                @endif
                                @if ($item['matched_in_content'] ?? false)
                                    <span class="mt-0.5 inline-flex items-center rounded-full bg-primary-50 px-1.5 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-200">Matched inside file</span>
                                @endif
                                @if ($item['tags']->isNotEmpty())
                                    <span class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($item['tags'] as $tag)
                                            <span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $tagColorClasses[$tag->color] ?? $tagColorClasses['gray'] }}">{{ $tag->name }}</span>
                                        @endforeach
                                    </span>
                                @endif
                            </span>
                        </x-drive.item>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- List --}}
        <div x-show="view === 'list'" x-cloak wire:loading.class.delay.shortest="opacity-50" wire:target="openFolder" class="mt-4 rounded-lg bg-white ring-1 ring-gray-200">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="w-10 rounded-tl-lg px-4 py-2.5">
                            @php $itemKeys = $this->items->pluck('key')->values()->all(); @endphp
                            {{-- Keyed by its items so it starts fresh whenever the list changes. --}}
                            <input
                                type="checkbox"
                                wire:key="select-all-{{ md5(implode(',', $itemKeys)) }}"
                                x-data="{ keys: @js($itemKeys) }"
                                @change="$wire.selected = $wire.selected.length >= keys.length ? [] : [...keys]"
                                :checked="$wire.selected.length > 0 && $wire.selected.length >= keys.length"
                                class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                            >
                        </th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <button type="button" wire:click="sortByField('name')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                Name
                                @if ($sortBy === 'name')
                                    <svg class="size-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 01-1.06.02L10 9.06l-3.71 3.75a.75.75 0 11-1.08-1.04l4.25-4.5a.75.75 0 011.08 0l4.25 4.5a.75.75 0 01-.02 1.06z" clip-rule="evenodd" /></svg>
                                @endif
                            </button>
                        </th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Action</th>
                        <th class="rounded-tr-lg px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:rounded-tr-none">Status</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Uploaded by</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">
                            <button type="button" wire:click="sortByField('date')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                Modified
                                @if ($sortBy === 'date')
                                    <svg class="size-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 01-1.06.02L10 9.06l-3.71 3.75a.75.75 0 11-1.08-1.04l4.25-4.5a.75.75 0 011.08 0l4.25 4.5a.75.75 0 01-.02 1.06z" clip-rule="evenodd" /></svg>
                                @endif
                            </button>
                        </th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell sm:rounded-tr-lg">
                            <button type="button" wire:click="sortByField('size')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                Size
                                @if ($sortBy === 'size')
                                    <svg class="size-3 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 01-1.06.02L10 9.06l-3.71 3.75a.75.75 0 11-1.08-1.04l4.25-4.5a.75.75 0 011.08 0l4.25 4.5a.75.75 0 01-.02 1.06z" clip-rule="evenodd" /></svg>
                                @endif
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($this->items as $item)
                        @php $folder = $item['type'] === 'folder' ? $item['model'] : null; @endphp
                        @php $document = $item['type'] === 'document' ? $item['model'] : null; @endphp
                        <tr
                            wire:key="list-{{ $item['key'] }}"
                            @click="clickItem($event, '{{ $item['key'] }}')"
                            @contextmenu.prevent="openMenuAt('{{ $item['key'] }}', $event.clientX, $event.clientY)"
                            :class="isSelected('{{ $item['key'] }}') || hasMenuOpen('{{ $item['key'] }}') ? 'bg-primary-50' : 'hover:bg-gray-50'"
                            class="cursor-pointer select-none [&:last-child>td:first-child]:rounded-bl-lg [&:last-child>td:last-child]:rounded-br-lg"
                        >
                            <td class="px-4 py-3">
                                <input type="checkbox" wire:model="selected" value="{{ $item['key'] }}" class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            </td>

                            @if ($folder)
                                <td class="px-4 py-3" colspan="1">
                                    <x-drive.item :item="$item" :show-checkbox="false" :show-dots="false" class="flex items-center gap-2 text-left">
                                        <svg class="size-5 shrink-0 {{ $folderColorClasses[$folder->color] ?? 'text-primary-600' }}" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                        <x-drive.item-name :item="$item" class="font-medium" />
                                        @if ($folder->isRestricted())
                                            <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" /></svg>
                                        @endif
                                    </x-drive.item>
                                    @if ($item['location'])
                                        <p class="mt-0.5 pl-7 text-xs text-gray-400">In {{ $item['location'] }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-drive.menu-button :key="$item['key']" />
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-400">
                                    @if ($folder->parent_id === null && $folder->team_id === null && auth()->user()->isAdmin())
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">No team</span>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $folder->user->name }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell" title="{{ $folder->created_at->format('M j, Y g:i A') }}">{{ $folder->created_at->diffForHumans() }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $folder->children_count }} folders &middot; {{ $folder->documents_count }} files</td>
                            @else
                                <td class="px-4 py-3">
                                    <x-drive.item :item="$item" :show-checkbox="false" :show-dots="false" class="flex items-center gap-2 text-left">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <x-drive.item-name :item="$item" :previewable="$document->isPreviewable()" />
                                    </x-drive.item>
                                    @if ($document->code || $document->title)
                                        <p class="mt-0.5 pl-7 text-xs text-gray-500">{{ collect([$document->code, $document->title])->filter()->join(' · ') }}</p>
                                    @endif
                                    @if ($document->isRejected() && $document->rejection_reason && $document->user_id === auth()->id())
                                        <p class="mt-0.5 pl-7 text-xs text-red-600">Rejected: {{ $document->rejection_reason }}</p>
                                    @endif
                                    @if ($document->newerVersion()?->isRejected() && $document->user_id === auth()->id())
                                        <p class="mt-0.5 pl-7 text-xs text-red-600">Version {{ $document->newerVersion()->version_label }} rejected: {{ $document->newerVersion()->rejection_reason }}</p>
                                    @endif
                                    @if ($item['location'])
                                        <p class="mt-0.5 pl-7 text-xs text-gray-400">In {{ $item['location'] }}</p>
                                    @endif
                                    @if ($item['matched_in_content'] ?? false)
                                        <p class="mt-0.5 pl-7"><span class="inline-flex items-center rounded-full bg-primary-50 px-1.5 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-200">Matched inside file</span></p>
                                    @endif
                                    @if ($item['tags']->isNotEmpty())
                                        <p class="mt-1 flex flex-wrap gap-1 pl-7">
                                            @foreach ($item['tags'] as $tag)
                                                <span class="inline-flex items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $tagColorClasses[$tag->color] ?? $tagColorClasses['gray'] }}">{{ $tag->name }}</span>
                                            @endforeach
                                        </p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-drive.menu-button :key="$item['key']" />
                                </td>
                                <td class="px-4 py-3">
                                    <x-drive.document-status :document="$document" :to-read="$this->menuItems[$item['key']]['to_read']" />
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->user->name }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell" title="{{ $document->created_at->format('M j, Y g:i A') }}">{{ $document->created_at->diffForHumans() }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ number_format($document->size / 1024, 1) }} KB</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- New Folder Modal. Like the upload one, it's always on the page so that it opens without waiting for the server. --}}
    <div x-show="$wire.showNewFolderModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" @click.self="$wire.showNewFolderModal = false" @keydown.escape="$wire.showNewFolderModal = false">
        <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">New folder</h2>
            <form wire:submit="createFolder" @submit="newFolderSent = true" class="mt-4">
                <x-input-label for="newFolderName" value="Folder name" />
                <x-text-input wire:model="newFolderName" id="newFolderName" class="mt-1 block w-full" autocomplete="off" />
                <div x-show="newFolderSent"><x-input-error :messages="$errors->get('newFolderName')" class="mt-2" /></div>

                @if (! $this->currentFolder && (auth()->user()->isAdmin() || $this->folderTeams->count() > 1))
                    <x-input-label for="newFolderTeamId" value="Team" class="mt-4" />
                    <select wire:model="newFolderTeamId" id="newFolderTeamId" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">{{ auth()->user()->isAdmin() ? 'No team (only admins can add files)' : 'Choose a team…' }}</option>
                        @foreach ($this->folderTeams as $team)
                            <option value="{{ $team->id }}">{{ $team->name }}</option>
                        @endforeach
                    </select>
                    <div x-show="newFolderSent"><x-input-error :messages="$errors->get('newFolderTeamId')" class="mt-2" /></div>
                @elseif (! $this->currentFolder && $this->folderTeams->isNotEmpty())
                    <p class="mt-2 text-sm text-gray-500">For the {{ $this->folderTeams->first()->name }} team.</p>
                @endif

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" @click="$wire.showNewFolderModal = false" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                    <x-primary-button>Create</x-primary-button>
                </div>
            </form>
        </div>
    </div>

    {{-- Rename Modal --}}
    @if ($renamingKey)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="cancelRename">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Rename</h2>
                <form wire:submit="saveRename" class="mt-4">
                    <x-input-label for="renamingName" value="Name" />
                    <x-text-input wire:model="renamingName" id="renamingName" class="mt-1 block w-full" autofocus />
                    <x-input-error :messages="$errors->get('renamingName')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="cancelRename" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Bulk Tag Modal --}}
    @if ($showBulkTagModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeBulkTag">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Tag {{ count($selected) }} item(s)</h2>
                <p class="mt-1 text-sm text-gray-500">Adds one tag to every selected document. Folders in the selection are skipped.</p>

                <form wire:submit="applyBulkTag" class="mt-4">
                    <x-input-label for="newBulkTagName" value="Tag name" />
                    <input
                        wire:model="newBulkTagName"
                        id="newBulkTagName"
                        list="existing-tag-names-bulk"
                        autofocus
                        placeholder="e.g. Contract, Q3, Urgent"
                        class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
                    >
                    <datalist id="existing-tag-names-bulk">
                        @foreach ($this->allTags as $tag)
                            <option value="{{ $tag->name }}"></option>
                        @endforeach
                    </datalist>
                    <x-input-error :messages="$errors->get('newBulkTagName')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="closeBulkTag" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Apply tag</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Files dropped on the page have no window of their own to show progress in. --}}
    <div x-show="(uploading || uploadError) && ! $wire.showUploadModal" x-cloak class="fixed bottom-4 right-4 z-50 w-80 max-w-[calc(100vw-2rem)] rounded-lg bg-white p-4 shadow-xl ring-1 ring-gray-200">
        <x-drive.upload-progress />
        <div x-show="uploadError" class="flex items-start justify-between gap-3 text-sm">
            <p class="text-red-600">The files failed to upload. They may be over 50MB, or the connection was interrupted.</p>
            <button type="button" @click="uploadError = false" class="font-medium text-gray-600 hover:text-gray-900">Close</button>
        </div>
    </div>

    {{-- Upload Modal --}}
    <div x-show="$wire.showUploadModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" @click.self="closeUpload()" @keydown.escape="closeUpload()">
        <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Upload PDF files</h2>
            <p class="mt-1 text-sm text-gray-500">Only PDFs can be uploaded, up to 50MB each. Others can open them once they're approved.</p>

            <form wire:submit="uploadFiles" @submit="uploadSent = true" class="mt-4">
                <input
                    type="file"
                    x-ref="uploadInput"
                    wire:model="uploads"
                    accept=".pdf,application/pdf"
                    multiple
                    x-on:livewire-upload-start="startUpload()"
                    x-on:livewire-upload-progress="uploadProgress = $event.detail.progress"
                    x-on:livewire-upload-finish="uploading = false"
                    x-on:livewire-upload-cancel="uploading = false"
                    x-on:livewire-upload-error="uploading = false; uploadError = true"
                    class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100"
                />
                <div x-show="uploadSent"><x-input-error :messages="$errors->get('uploads.*')" class="mt-2" /></div>

                <p x-show="uploadError" x-cloak class="mt-2 text-sm text-red-600">
                    One or more files failed to upload. They may exceed the 50MB size limit, or the connection was interrupted &mdash; please try again.
                </p>

                <x-drive.upload-progress class="mt-4" />

                @if ($uploads)
                    <ul class="mt-3 space-y-1 text-sm text-gray-600">
                        @foreach ($uploads as $file)
                            <li class="truncate">&bull; {{ $file->getClientOriginalName() }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($this->uploadReplacements->isNotEmpty())
                    <div class="mt-4 rounded-md bg-gray-50 p-4 ring-1 ring-inset ring-gray-200">
                        <p class="text-sm font-medium text-gray-900">Already in this folder, so a new version will be added:</p>
                        <ul class="mt-1 space-y-1 text-sm text-gray-600">
                            @foreach ($this->uploadReplacements as $replaced)
                                <li class="break-words">{{ $replaced->original_name }} (V{{ $replaced->version_label }} becomes V{{ $replaced->nextVersionLabel('minor') }} if minor, V{{ $replaced->nextVersionLabel('major') }} if major)</li>
                            @endforeach
                        </ul>
                        <div class="mt-4">
                            <x-drive.change-fields type-model="uploadChangeType" notes-model="uploadNotes" />
                        </div>
                    </div>
                @endif

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" @click="closeUpload()" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                    <x-primary-button x-bind:disabled="uploading || ! $wire.uploads.length">
                        <span wire:loading.remove wire:target="uploadFiles">Upload</span>
                        <span wire:loading wire:target="uploadFiles">Saving&hellip;</span>
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

    {{-- New Version Modal --}}
    @if ($this->newVersionDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeNewVersion">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Add new version</h2>
                <p class="mt-1 truncate text-sm font-medium text-gray-700" title="{{ $this->newVersionDocument->original_name }}">{{ $this->newVersionDocument->original_name }}</p>
                <p class="mt-1 text-sm text-gray-500">
                    The document keeps its name whatever the new file is called, and version {{ $this->newVersionDocument->version_label }} stays in the version history. The new version has to be a PDF.
                    @if (auth()->user()->isSuperAdmin())
                        It's approved straight away.
                    @elseif ($this->newVersionDocument->isApproved())
                        Everyone keeps using version {{ $this->newVersionDocument->version_label }} until the new one is approved.
                    @else
                        Others can't open the document until it's approved.
                    @endif
                    @if ($this->newVersionDocument->pendingVersion)
                        It replaces version {{ $this->newVersionDocument->pendingVersion->version_label }}, which is still waiting for approval.
                    @endif
                </p>

                <form wire:submit="saveNewVersion" class="mt-4" x-data="{ uploadError: false, uploading: false, uploadProgress: 0, ready: false }">
                    <input
                        type="file"
                        wire:model="newVersionFile"
                        accept=".pdf,application/pdf"
                        x-on:livewire-upload-start="uploading = true; uploadProgress = 0; uploadError = false; ready = false"
                        x-on:livewire-upload-progress="uploadProgress = $event.detail.progress"
                        x-on:livewire-upload-finish="uploading = false; ready = true"
                        x-on:livewire-upload-cancel="uploading = false"
                        x-on:livewire-upload-error="uploading = false; uploadError = true"
                        class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100"
                    />
                    <x-input-error :messages="$errors->get('newVersionFile')" class="mt-2" />

                    <p x-show="uploadError" x-cloak class="mt-2 text-sm text-red-600">
                        The file failed to upload. It may exceed the 50MB size limit, or the connection was interrupted &mdash; please try again.
                    </p>

                    <x-drive.upload-progress class="mt-4" />

                    <div class="mt-5">
                        <x-drive.change-fields
                            type-model="newVersionChangeType"
                            notes-model="newVersionNotes"
                            :minor-label="$this->newVersionDocument->nextVersionLabel('minor')"
                            :major-label="$this->newVersionDocument->nextVersionLabel('major')"
                        />
                    </div>

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="closeNewVersion" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button x-bind:disabled="uploading || ! ready">
                            <span wire:loading.remove wire:target="saveNewVersion">Add version</span>
                            <span wire:loading wire:target="saveNewVersion">Saving&hellip;</span>
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @include('livewire.drive.partials.document-control')

    {{-- Review Dates Modal --}}
    @if ($this->reviewPeriodFolder)
        @php $inheritedMonths = $this->reviewPeriodFolder->parent?->reviewMonths(); @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeReviewPeriod">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Review dates</h2>
                <p class="mt-1 truncate text-sm font-medium text-gray-700">{{ $this->reviewPeriodFolder->name }}</p>
                <p class="mt-1 text-sm text-gray-500">How often each document in this folder has to be reviewed, counted from its approval or last review. The owner and approvers get an email 30 days before. Subfolders follow this unless they have their own.</p>

                <form wire:submit="saveReviewPeriod" class="mt-4">
                    <x-input-label for="reviewPeriod" value="Review documents" />
                    <select wire:model="reviewPeriod" id="reviewPeriod" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        @if ($this->reviewPeriodFolder->parent_id)
                            <option value="">Same as the folder above ({{ lcfirst($this::reviewPeriodLabel($inheritedMonths)) }})</option>
                            <option value="0">No review dates</option>
                        @else
                            <option value="">No review dates</option>
                        @endif
                        @foreach ($this::REVIEW_PERIODS as $months => $label)
                            <option value="{{ $months }}">Every {{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('reviewPeriod')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="closeReviewPeriod" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Folder Settings Modal --}}
    @if ($this->managingFolder)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeFolderSettings">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ $this->managingFolder->name }} &mdash; access</h2>
                <p class="mt-1 text-sm text-gray-500">
                    @if ($this->managingFolderInheritsFrom)
                        This folder follows the access list of &ldquo;{{ $this->managingFolderInheritsFrom->name }}&rdquo;. Add a person or team below to give it its own list instead.
                    @elseif ($this->managingFolder->isRestricted())
                        Only the people and teams listed below can see this folder. Viewers can only open files; editors can also upload; approvers can also approve uploads. Only people in the folder's own team can be editors or approvers. Subfolders follow this list unless they have their own.
                    @else
                        Everyone can preview approved files here, and the folder's team can upload. Add a person or team below to make it private.
                    @endif
                </p>

                @can('assignTeam', $this->managingFolder)
                    <form wire:submit="saveFolderTeam" class="mt-4 border-b border-gray-100 pb-4">
                        <x-input-label for="managingFolderTeamId" value="This folder belongs to" />
                        <div class="mt-1 flex items-center gap-2">
                            <select wire:model="managingFolderTeamId" id="managingFolderTeamId" class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                <option value="">No team (only admins can add files)</option>
                                @foreach ($this->allTeams as $team)
                                    <option value="{{ $team->id }}">{{ $team->name }}</option>
                                @endforeach
                            </select>
                            <x-primary-button>Save</x-primary-button>
                        </div>
                        <x-input-error :messages="$errors->get('managingFolderTeamId')" class="mt-2" />
                        <x-action-message on="folder-team-saved" class="mt-2">Saved.</x-action-message>
                    </form>
                @else
                    <p class="mt-3 text-sm text-gray-700">Team: {{ $this->managingFolder->teamFolder()?->team->name ?? 'none yet' }}</p>
                @endcan

                <ul class="mt-4 max-h-56 space-y-1 overflow-y-auto">
                    @forelse ($this->managingFolder->permissions as $permission)
                        <li wire:key="perm-{{ $permission->id }}" class="flex items-center justify-between rounded-md px-2 py-1.5 hover:bg-gray-50">
                            <div class="flex items-center gap-2">
                                @if ($permission->isTeamGrant())
                                    <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                @endif
                                <span class="text-sm text-gray-900">{{ $permission->subjectName() }}</span>
                                @if ($permission->isTeamGrant())
                                    <span class="text-xs text-gray-400">(team)</span>
                                @endif
                                <span @class([
                                    'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                                    'bg-teal-50 text-teal-700 ring-teal-200' => $permission->isApprover(),
                                    'bg-primary-50 text-primary-700 ring-primary-200' => $permission->isEditor(),
                                    'bg-gray-100 text-gray-600 ring-gray-200' => $permission->isViewer(),
                                ])>
                                    {{ $permission->label() }}
                                </span>
                            </div>
                            <button type="button" wire:click="removeFolderPermission({{ $permission->id }})" class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button>
                        </li>
                    @empty
                        <li class="px-2 py-1.5 text-sm text-gray-500">{{ $this->managingFolderInheritsFrom ? 'No one has been added to this folder directly.' : 'No one has been assigned yet.' }}</li>
                    @endforelse
                </ul>

                <div class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                    <form wire:submit="addFolderUser" class="flex items-end gap-2">
                        <div class="flex-1">
                            <x-input-label value="Add person" />
                            <select wire:model="newPermissionUserId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">Select a person&hellip;</option>
                                @foreach ($this->allUsers as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label value="As" />
                            <select wire:model="newPermissionAccess" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="viewer">Can view</option>
                                <option value="editor">Can edit</option>
                                <option value="approver">Approver</option>
                            </select>
                        </div>
                        <x-primary-button>Add</x-primary-button>
                    </form>
                    <x-input-error :messages="$errors->get('newPermissionUserId')" />

                    @if ($this->allTeams->isNotEmpty())
                        <form wire:submit="addFolderTeam" class="flex items-end gap-2">
                            <div class="flex-1">
                                <x-input-label value="Add team" />
                                <select wire:model="newPermissionTeamId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">Select a team&hellip;</option>
                                    @foreach ($this->allTeams as $team)
                                        <option value="{{ $team->id }}">{{ $team->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label value="As" />
                                <select wire:model="newPermissionAccess" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="viewer">Can view</option>
                                    <option value="editor">Can edit</option>
                                    <option value="approver">Approver</option>
                                </select>
                            </div>
                            <x-primary-button>Add</x-primary-button>
                        </form>
                        <x-input-error :messages="$errors->get('newPermissionTeamId')" />
                    @endif
                </div>

                <div class="mt-4 text-right">
                    <button type="button" wire:click="closeFolderSettings" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Folder Details Modal --}}
    @if ($this->folderDetails)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeFolderDetails">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-center gap-2">
                    <svg class="size-6 shrink-0 {{ $folderColorClasses[$this->folderDetails->color] ?? 'text-primary-600' }}" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                    <h2 class="text-lg font-medium text-gray-900">{{ $this->folderDetails->name }}</h2>
                </div>

                <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">Document reviews</dt>
                    <dd class="text-gray-900">{{ $this::reviewPeriodLabel($this->folderDetails->reviewMonths()) }}</dd>

                    <dt class="text-gray-500">Location</dt>
                    <dd class="text-gray-900">{{ $this->folderDetails->parent?->name ?? 'Drive (root)' }}</dd>
                    <dt class="text-gray-500">Team</dt>
                    <dd class="text-gray-900">{{ $this->folderDetails->teamFolder()?->team->name ?? 'No team' }}</dd>
                    <dt class="text-gray-500">Created by</dt>
                    <dd class="text-gray-900">{{ $this->folderDetails->user->name }}</dd>
                    <dt class="text-gray-500">Created</dt>
                    <dd class="text-gray-900" title="{{ $this->folderDetails->created_at->format('M j, Y g:i A') }}">{{ $this->folderDetails->created_at->diffForHumans() }}</dd>
                    <dt class="text-gray-500">Contents</dt>
                    <dd class="text-gray-900">{{ $this->folderDetails->children_count }} folders &middot; {{ $this->folderDetails->documents_count }} files</dd>
                </dl>

                <div class="mt-5 border-t border-gray-100 pt-4">
                    <h3 class="text-sm font-medium text-gray-900">Access</h3>
                    @if (! $this->folderDetailsAccessSource)
                        <p class="mt-1 text-sm text-gray-500">Everyone can preview approved files here.</p>
                    @else
                        @php
                            $grouped = $this->folderDetailsAccessSource->permissions->groupBy('access');
                            $accessGroups = [
                                'approver' => 'Approvers (can view, edit & approve)',
                                'editor' => 'Editors (can view & edit)',
                                'viewer' => 'Viewers (view only)',
                            ];
                        @endphp
                        @unless ($this->folderDetailsAccessSource->is($this->folderDetails))
                            <p class="mt-1 text-sm text-gray-500">Follows the access list of &ldquo;{{ $this->folderDetailsAccessSource->name }}&rdquo;.</p>
                        @endunless
                        <div class="mt-2 space-y-3">
                            @foreach ($accessGroups as $accessKey => $accessLabel)
                                @if ($grouped->has($accessKey))
                                    <div>
                                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ $accessLabel }}</p>
                                        <ul class="mt-1 space-y-1">
                                            @foreach ($grouped->get($accessKey) as $permission)
                                                <li class="flex items-center gap-1.5 text-sm text-gray-700">
                                                    @if ($permission->isTeamGrant())
                                                        <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                                    @endif
                                                    {{ $permission->subjectName() }}
                                                    @if ($permission->isTeamGrant())
                                                        <span class="text-xs text-gray-400">(team)</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="mt-5 border-t border-gray-100 pt-4">
                    <h3 class="text-sm font-medium text-gray-900">Access history</h3>
                    @if ($this->folderDetailsPermissionActivities->isEmpty())
                        <p class="mt-1 text-sm text-gray-500">No access changes recorded yet.</p>
                    @else
                        <ul class="mt-2 max-h-48 space-y-2 overflow-y-auto">
                            @foreach ($this->folderDetailsPermissionActivities as $activity)
                                <li class="flex items-start gap-2 text-sm">
                                    <span @class([
                                        'mt-0.5 inline-flex items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset shrink-0',
                                        'bg-green-50 text-green-700 ring-green-200' => $activity->action === 'granted',
                                        'bg-red-50 text-red-700 ring-red-200' => $activity->action === 'revoked',
                                        'bg-amber-50 text-amber-700 ring-amber-200' => $activity->action === 'changed',
                                    ])>
                                        {{ ucfirst($activity->action) }}
                                    </span>
                                    <span class="min-w-0 flex-1 text-gray-700">
                                        {{ $activity->summary() }}
                                        <span class="text-gray-400" title="{{ $activity->created_at->format('M j, Y g:i A') }}">&middot; {{ $activity->created_at->diffForHumans() }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="mt-5 border-t border-gray-100 pt-4">
                    <h3 class="text-sm font-medium text-gray-900">File history</h3>
                    @if ($this->folderDetailsActivities->isEmpty())
                        <p class="mt-1 text-sm text-gray-500">No file activity recorded yet.</p>
                    @else
                        <ul class="mt-2 max-h-48 space-y-2 overflow-y-auto">
                            @foreach ($this->folderDetailsActivities as $activity)
                                <li class="flex items-start gap-2 text-sm">
                                    <span @class([
                                        'mt-0.5 inline-flex items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset shrink-0',
                                        'bg-green-50 text-green-700 ring-green-200' => $activity->action === 'uploaded',
                                        'bg-red-50 text-red-700 ring-red-200' => $activity->action === 'deleted',
                                        'bg-primary-50 text-primary-700 ring-primary-200' => in_array($activity->action, ['restored', 'version_restored', 'resubmitted', 'read_requested', 'read_confirmed'], true),
                                        'bg-amber-50 text-amber-700 ring-amber-200' => $activity->action === 'versioned',
                                    ])>
                                        {{ $activity->label() }}
                                    </span>
                                    <span class="min-w-0 flex-1 text-gray-700">
                                        <span class="font-medium text-gray-900">{{ $activity->document_name }}</span>
                                        by {{ $activity->user->name ?? 'a deleted user' }}
                                        <span class="text-gray-400" title="{{ $activity->created_at->format('M j, Y g:i A') }}">&middot; {{ $activity->created_at->diffForHumans() }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="mt-5 text-right">
                    <button type="button" wire:click="closeFolderDetails" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Version History Modal --}}
    @if ($this->versionHistoryDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeVersionHistory">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-center gap-2">
                    <svg class="size-6 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                    <h2 class="truncate text-lg font-medium text-gray-900">{{ $this->versionHistoryDocument->original_name }}</h2>
                </div>

                @php
                    $historyDocument = $this->versionHistoryDocument;
                    [$newerVersions, $olderVersions] = $this->versionHistoryVersions->partition(fn ($version) => $version->version_number > $historyDocument->current_version);
                    $currentUploader = $historyDocument->versionUploader ?? $historyDocument->user;
                    $currentUploadedAt = $historyDocument->version_uploaded_at ?? $historyDocument->created_at;
                @endphp

                <ul class="mt-4 max-h-80 space-y-2 overflow-y-auto">
                    @foreach ($newerVersions as $version)
                        <x-drive.version-row :document="$historyDocument" :version="$version" wire:key="version-{{ $version->id }}" />
                    @endforeach

                    <li class="flex items-center justify-between gap-3 rounded-md bg-primary-50 px-3 py-2 ring-1 ring-primary-200">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900">Version {{ $historyDocument->version_label }} <span class="font-normal text-primary-700">(current{{ $historyDocument->isApproved() ? '' : ', '.($historyDocument->isRejected() ? 'rejected' : 'pending approval') }})</span></p>
                            <p class="text-xs text-gray-500" title="{{ $currentUploadedAt->format('M j, Y g:i A') }}">{{ number_format($historyDocument->size / 1024, 1) }} KB &middot; {{ $currentUploader->name }} &middot; {{ $currentUploadedAt->diffForHumans() }}</p>
                            <x-drive.change-notes :type="$historyDocument->change_type" :notes="$historyDocument->change_notes" class="mt-1" />
                            @if ($historyDocument->approver)
                                <p class="text-xs text-gray-500">{{ $historyDocument->isApproved() ? 'Approved' : 'Rejected' }} by {{ $historyDocument->approver->name }}</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            @if ($historyDocument->isPreviewable())
                                <button type="button" wire:click="openPreview({{ $historyDocument->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Preview</button>
                            @endif
                            @can('download', $historyDocument)
                                <a href="{{ route('documents.download', $historyDocument) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
                            @endcan
                        </div>
                    </li>

                    @foreach ($olderVersions as $version)
                        <x-drive.version-row :document="$historyDocument" :version="$version" wire:key="version-{{ $version->id }}" />
                    @endforeach

                    @if ($this->versionHistoryVersions->isEmpty())
                        <li class="px-3 py-2 text-sm text-gray-500">No other versions yet.@can('addVersion', $historyDocument) Right-click the file and choose &ldquo;Add new version&rdquo; to update it.@endcan</li>
                    @endif
                </ul>

                <div class="mt-5 text-right">
                    <button type="button" wire:click="closeVersionHistory" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    @include('livewire.drive.partials.read-confirmations')

    {{-- Preview Modal --}}
    @if ($this->previewDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/80 px-4 py-8" wire:click.self="closePreview">
            <div class="flex h-[85vh] w-full max-w-4xl flex-col rounded-lg bg-white shadow-xl">
                <div class="flex shrink-0 items-center justify-between border-b border-gray-100 px-5 py-3">
                    <h2 class="truncate text-sm font-medium text-gray-900">{{ $this->previewDocument->original_name }}</h2>
                    <div class="flex shrink-0 items-center gap-4">
                        @can('download', $this->previewDocument)
                            <a href="{{ route('documents.download', $this->previewDocument) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
                        @endcan
                        <button type="button" wire:click="closePreview" class="text-gray-400 hover:text-gray-600">
                            <svg class="size-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
                    </div>
                </div>

                <x-drive.preview-content :document="$this->previewDocument" />

                @if ($this->documentsToRead->contains('id', $this->previewDocument->id))
                    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 rounded-b-lg border-t border-amber-200 bg-amber-50 px-5 py-3">
                        <p class="text-sm text-amber-800">
                            @error('read') {{ $message }} @else You've been asked to read this file and confirm it. @enderror
                        </p>
                        <x-primary-button type="button" wire:click="confirmRead({{ $this->previewDocument->id }})" wire:loading.attr="disabled" wire:target="confirmRead">I have read this</x-primary-button>
                    </div>
                @elseif ($this->previewConfirmation)
                    <p class="shrink-0 rounded-b-lg border-t border-green-200 bg-green-50 px-5 py-3 text-sm text-green-700">
                        You confirmed reading version {{ $this->previewDocument->version_label }} on {{ $this->previewConfirmation->created_at->format('M j, Y') }}.
                    </p>
                @endif
            </div>
        </div>
    @endif

    {{-- Comments Modal --}}
    @if ($this->commentsDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeComments">
            <div class="flex max-h-[85vh] w-full max-w-md flex-col rounded-lg bg-white p-6 shadow-xl">
                <div class="flex shrink-0 items-center gap-2">
                    <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                    <h2 class="truncate text-lg font-medium text-gray-900">{{ $this->commentsDocument->original_name }}</h2>
                </div>

                <ul class="mt-4 min-h-0 flex-1 space-y-4 overflow-y-auto">
                    @forelse ($this->documentComments as $comment)
                        <li class="flex gap-2.5" wire:key="comment-{{ $comment->id }}">
                            <div class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-xs font-semibold text-white">
                                {{ $comment->user?->initials() ?? '?' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <p class="text-sm font-medium text-gray-900">{{ $comment->user->name ?? 'Deleted user' }}</p>
                                    <p class="text-xs text-gray-400">{{ $comment->created_at->diffForHumans() }}</p>
                                </div>
                                <p class="mt-0.5 whitespace-pre-line break-words text-sm text-gray-700">{{ $comment->body }}</p>
                                @if ($comment->user_id === auth()->id() || auth()->user()->isAdmin())
                                    <button type="button" wire:click="deleteComment({{ $comment->id }})" wire:confirm="Delete this comment?" class="mt-0.5 text-xs font-medium text-gray-400 hover:text-red-600">
                                        Delete
                                    </button>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-gray-500">No comments yet.</li>
                    @endforelse
                </ul>

                <form wire:submit="addComment" class="mt-4 shrink-0 border-t border-gray-100 pt-4">
                    @can('comment', $this->commentsDocument)
                    <textarea wire:model="newCommentBody" rows="2" placeholder="Add a comment&hellip;" class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"></textarea>
                    <x-input-error class="mt-1" :messages="$errors->get('newCommentBody')" />
                    @endcan
                    <div class="mt-3 flex justify-end gap-3">
                        <button type="button" wire:click="closeComments" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                        @can('comment', $this->commentsDocument)
                            <x-primary-button>Comment</x-primary-button>
                        @endcan
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Tag Editor Modal --}}
    @if ($this->tagEditorDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeTagEditor">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-center gap-2">
                    <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v4.586a2.5 2.5 0 00.732 1.767l6.5 6.5a2.5 2.5 0 003.536 0l4.585-4.585a2.5 2.5 0 000-3.536l-6.5-6.5A2.5 2.5 0 0010.086 3H5.5zM6 8a1.5 1.5 0 100-3 1.5 1.5 0 000 3z" clip-rule="evenodd" /></svg>
                    <h2 class="truncate text-lg font-medium text-gray-900">{{ $this->tagEditorDocument->original_name }}</h2>
                </div>

                <ul class="mt-4 flex flex-wrap gap-1.5">
                    @forelse ($this->tagEditorDocument->tags as $tag)
                        <li class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-medium ring-1 ring-inset {{ $tagColorClasses[$tag->color] ?? $tagColorClasses['gray'] }}" wire:key="tag-editor-{{ $tag->id }}">
                            {{ $tag->name }}
                            <button type="button" wire:click="removeTag({{ $tag->id }})" class="text-current opacity-60 hover:opacity-100">
                                <svg class="size-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </button>
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">No tags yet.</li>
                    @endforelse
                </ul>

                <form wire:submit="addTag" class="mt-4 border-t border-gray-100 pt-4">
                    <x-input-label for="newTagName" value="Add a tag" />
                    <div class="mt-1 flex gap-2">
                        <input
                            wire:model="newTagName"
                            id="newTagName"
                            list="existing-tag-names"
                            placeholder="e.g. Contract, Q3, Urgent"
                            class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
                        >
                        <datalist id="existing-tag-names">
                            @foreach ($this->allTags as $tag)
                                <option value="{{ $tag->name }}"></option>
                            @endforeach
                        </datalist>
                        <x-primary-button>Add</x-primary-button>
                    </div>
                    <x-input-error class="mt-1" :messages="$errors->get('newTagName')" />
                </form>

                <div class="mt-4 flex justify-end">
                    <button type="button" wire:click="closeTagEditor" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Share Links Modal --}}
    @if ($this->shareLinksModel)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeShareLinks" x-data="{ copiedId: null, copiedPassword: false }">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-center gap-2">
                    <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" /></svg>
                    <h2 class="truncate text-lg font-medium text-gray-900">Share &ldquo;{{ $this->shareLinksModel->name ?? $this->shareLinksModel->original_name }}&rdquo;</h2>
                </div>
                <p class="mt-1 text-sm text-gray-500">Links never open by themselves. Visitors must enter the link's password, or log in with an account that can already open this {{ $this->shareLinksModel instanceof \App\Models\Folder ? 'folder' : 'file' }}.</p>

                <ul class="mt-4 max-h-80 space-y-2 overflow-y-auto">
                    @forelse ($this->shareLinksList as $link)
                        <li class="rounded-md bg-gray-50 p-3 text-sm" wire:key="share-link-{{ $link->id }}">
                            <div class="flex items-center justify-between gap-2">
                                <code class="min-w-0 select-all truncate text-xs text-gray-600">{{ route('share.show', $link->token) }}</code>
                                <div class="flex shrink-0 items-center gap-2">
                                    <button
                                        type="button"
                                        @click="copiedId = {{ $link->id }}; try { navigator.clipboard.writeText(@js(route('share.show', $link->token))) } catch (e) {} setTimeout(() => copiedId = null, 1200)"
                                        class="text-xs font-medium text-primary-700 hover:text-primary-900"
                                    >
                                        <span x-show="copiedId !== {{ $link->id }}">Copy</span>
                                        <span x-show="copiedId === {{ $link->id }}" x-cloak class="text-green-600">Copied!</span>
                                    </button>
                                    <button type="button" wire:click="revokeShareLink({{ $link->id }})" wire:confirm="Revoke this link? It will stop working immediately." class="text-xs font-medium text-red-600 hover:text-red-800">
                                        Revoke
                                    </button>
                                </div>
                            </div>
                            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-400">
                                <span @class([
                                    'inline-flex items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                                    'bg-amber-50 text-amber-700 ring-amber-200' => $link->isPrivate(),
                                    'bg-green-50 text-green-700 ring-green-200' => ! $link->isPrivate(),
                                ])>
                                    {{ $link->isPrivate() ? 'Chosen people only' : ($link->hasPassword() ? 'Password or login' : 'Login only') }}
                                </span>
                                @if ($link->isPrivate() && $link->hasPassword())
                                    <span>Password also required</span>
                                @endif
                                @if ($link->password_changed_at && ! $link->passwordIsOld())
                                    <span>Password set {{ $link->password_changed_at->diffForHumans() }}</span>
                                @endif
                                @if ($link->expires_at)
                                    <span>Expires {{ $link->expires_at->diffForHumans() }}</span>
                                @endif
                                <span>{{ $link->access_count }} {{ \Illuminate\Support\Str::plural('view', $link->access_count) }}</span>
                            </p>
                            @if ($link->isPrivate())
                                <p class="mt-1 text-xs text-gray-500">
                                    {{ $link->authorizedUsers->isNotEmpty() ? 'Shared with: '.$link->authorizedUsers->pluck('name')->join(', ') : 'Shared with no one yet — only you and admins can open it.' }}
                                </p>
                            @endif
                            @if ($link->passwordIsOld())
                                <div class="mt-2 flex items-start gap-2 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-inset ring-amber-200">
                                    <svg class="mt-px size-4 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                                    <p class="min-w-0 flex-1">
                                        <span class="font-medium">{{ $link->password_changed_at ? 'This password was set '.$link->password_changed_at->diffForHumans().'.' : 'This password is old.' }}</span>
                                        We advise changing it every {{ \App\Models\ShareLink::PASSWORD_MAX_AGE_DAYS }} days, and whenever someone who knows it no longer needs access.
                                    </p>
                                    <button
                                        type="button"
                                        wire:click="resetSharePassword({{ $link->id }})"
                                        wire:confirm="Create a new password? The old one will stop working immediately."
                                        class="shrink-0 font-medium text-amber-900 underline hover:text-amber-950"
                                    >
                                        Change now
                                    </button>
                                </div>
                            @endif
                            @if ($revealedSharePassword !== null && $revealedShareLinkId === $link->id)
                                <div class="mt-2 rounded-md bg-white px-3 py-2 ring-1 ring-inset ring-gray-200">
                                    <p class="flex items-center justify-between gap-2 text-sm text-gray-900">
                                        <span>Password: <code class="select-all font-semibold">{{ $revealedSharePassword }}</code></span>
                                        <span class="flex shrink-0 items-center gap-3">
                                            <button
                                                type="button"
                                                @click="copiedPassword = true; try { navigator.clipboard.writeText(@js($revealedSharePassword)) } catch (e) {} setTimeout(() => copiedPassword = false, 1200)"
                                                class="text-xs font-medium text-primary-700 hover:text-primary-900"
                                            >
                                                <span x-show="! copiedPassword">Copy password</span>
                                                <span x-show="copiedPassword" x-cloak class="text-green-600">Copied!</span>
                                            </button>
                                            <button type="button" wire:click="hideSharePassword" class="text-xs font-medium text-gray-500 hover:text-gray-700">Hide</button>
                                        </span>
                                    </p>
                                    <p class="mt-0.5 text-xs text-gray-500">Send it separately from the link, for example in a different message.</p>
                                </div>
                            @endif
                            @if (! $link->isPrivate() || $link->hasPassword())
                                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs">
                                    @if ($link->canShowPassword() && $revealedShareLinkId !== $link->id)
                                        <button type="button" wire:click="showSharePassword({{ $link->id }})" class="font-medium text-primary-700 hover:text-primary-900">
                                            Show password
                                        </button>
                                    @elseif ($link->hasPassword() && ! $link->canShowPassword())
                                        <span class="text-gray-400" title="This password was set before passwords could be shown again. Make a new one to be able to see it here.">Password can't be shown</span>
                                    @endif
                                    <button
                                        type="button"
                                        wire:click="resetSharePassword({{ $link->id }})"
                                        @if ($link->hasPassword()) wire:confirm="Create a new password? The old one will stop working immediately." @endif
                                        class="font-medium text-primary-700 hover:text-primary-900"
                                    >
                                        {{ $link->hasPassword() ? 'New password' : 'Add a password' }}
                                    </button>
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">No share links yet.</li>
                    @endforelse
                </ul>

                <form wire:submit="createShareLink" class="mt-4 space-y-3 border-t border-gray-100 pt-4" x-data="{ visibility: @entangle('newShareVisibility') }">
                    <div>
                        <x-input-label value="Who can open the new link" />
                        <div class="mt-1 flex gap-4">
                            <label class="flex items-center gap-1.5 text-sm text-gray-700">
                                <input type="radio" wire:model="newShareVisibility" value="public" class="border-gray-300 text-primary-600 focus:ring-primary-500">
                                Password or login
                            </label>
                            <label class="flex items-center gap-1.5 text-sm text-gray-700">
                                <input type="radio" wire:model="newShareVisibility" value="private" class="border-gray-300 text-primary-600 focus:ring-primary-500">
                                Chosen people only
                            </label>
                        </div>
                    </div>

                    <div x-show="visibility === 'private'" x-cloak>
                        <x-input-label for="newShareAuthorizedUserIds" value="Choose people" />
                        <select wire:model="newShareAuthorizedUserIds" id="newShareAuthorizedUserIds" multiple size="4" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            @foreach ($this->allUsers as $user)
                                <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">They'll need to sign in with one of these accounts. You and admins can always open it.</p>
                        <x-input-error :messages="$errors->get('newShareAuthorizedUserIds')" class="mt-1" />
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <x-input-label for="newSharePassword" value="Password" />
                            <x-text-input wire:model="newSharePassword" id="newSharePassword" type="text" class="mt-1 block w-full" autocomplete="off" x-bind:placeholder="visibility === 'private' ? 'Optional extra step' : 'Blank = create one for me'" />
                            <x-input-error :messages="$errors->get('newSharePassword')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="newShareExpiresAt" value="Expires (optional)" />
                            <input wire:model="newShareExpiresAt" id="newShareExpiresAt" type="datetime-local" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            <x-input-error :messages="$errors->get('newShareExpiresAt')" class="mt-1" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-3">
                        <button type="button" wire:click="closeShareLinks" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                        <x-primary-button>Create link</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Read Receipts / Access History Modal --}}
    @if ($this->accessHistoryDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeAccessHistory">
            <div class="flex max-h-[80vh] w-full max-w-md flex-col rounded-lg bg-white p-6 shadow-xl">
                <div class="flex shrink-0 items-center gap-2">
                    <svg class="size-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    <h2 class="truncate text-lg font-medium text-gray-900">Read receipts &ndash; {{ $this->accessHistoryDocument->original_name }}</h2>
                </div>
                <p class="mt-1 shrink-0 text-sm text-gray-500">Who has viewed or downloaded this file.</p>

                <ul class="mt-4 min-h-0 flex-1 space-y-3 overflow-y-auto">
                    @forelse ($this->accessHistoryList as $access)
                        <li class="flex items-center gap-2.5 text-sm" wire:key="access-{{ $access->id }}">
                            <div class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-xs font-semibold text-white">
                                {{ $access->user?->initials() ?? '?' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-gray-900">
                                    <span class="font-medium">{{ $access->user->name ?? 'Deleted user' }}</span>
                                    {{ strtolower($access->label()) }} this file
                                </p>
                                <p class="text-xs text-gray-400">{{ $access->created_at->diffForHumans() }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-gray-500">No one has viewed or downloaded this file yet.</li>
                    @endforelse
                </ul>

                <div class="mt-4 flex shrink-0 justify-end border-t border-gray-100 pt-4">
                    <button type="button" wire:click="closeAccessHistory" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Move / Copy Modal --}}
    @if ($showMoveModal || $showCopyModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeOrganizeModal">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ $showMoveModal ? 'Move to' : 'Copy to' }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ auth()->user()->isAdmin() ? "Choose a destination folder, or leave unselected for Drive's root." : "Choose one of your teams' folders." }}</p>

                <x-text-input wire:model.live.debounce.300ms="folderPickerSearch" placeholder="Search folders&hellip;" class="mt-4 block w-full" />

                <ul class="mt-3 max-h-64 space-y-1 overflow-y-auto">
                    @if (auth()->user()->isAdmin())
                    <li>
                        <button
                            type="button"
                            wire:click="$set('destinationFolderId', null)"
                            @class([
                                'flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-gray-50',
                                'bg-primary-50 text-primary-700' => $destinationFolderId === null,
                                'text-gray-700' => $destinationFolderId !== null,
                            ])
                        >
                            <svg class="size-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9.293 2.293a1 1 0 011.414 0l7 7A1 1 0 0117 11h-1v6a1 1 0 01-1 1h-3a1 1 0 01-1-1v-3h-2v3a1 1 0 01-1 1H5a1 1 0 01-1-1v-6H3a1 1 0 01-.707-1.707l7-7z" clip-rule="evenodd" /></svg>
                            Drive (root)
                        </button>
                    </li>
                    @endif
                    @forelse ($this->destinationFolders as $destination)
                        <li>
                            <button
                                type="button"
                                wire:click="$set('destinationFolderId', {{ $destination->id }})"
                                @class([
                                    'flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-gray-50',
                                    'bg-primary-50 text-primary-700' => $destinationFolderId === $destination->id,
                                    'text-gray-700' => $destinationFolderId !== $destination->id,
                                ])
                            >
                                <svg class="size-4 shrink-0 text-primary-500" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                <span class="truncate">{{ $destination->name }}</span>
                            </button>
                        </li>
                    @empty
                        <li class="px-2 py-1.5 text-sm text-gray-500">No matching folders.</li>
                    @endforelse
                </ul>
                <x-input-error :messages="$errors->get('destinationFolderId')" class="mt-2" />

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" wire:click="closeOrganizeModal" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                    @if ($showMoveModal)
                        <x-primary-button wire:click="confirmMove">Move here</x-primary-button>
                    @else
                        <x-primary-button wire:click="confirmCopy">Copy here</x-primary-button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <x-confirm-modal />
    </div>
    </div>
