<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8" x-data="{ view: localStorage.getItem('drive-view') || 'grid' }" x-effect="localStorage.setItem('drive-view', view)">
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
            <button type="button" wire:click="$set('showNewFolderModal', true)" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
                New Folder
            </button>
            <button type="button" wire:click="$set('showUploadModal', true)" class="inline-flex items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v8.69l2.72-2.72a.75.75 0 1 1 1.06 1.06l-4 4a.75.75 0 0 1-1.06 0l-4-4a.75.75 0 0 1 1.06-1.06l2.72 2.72V3.75A.75.75 0 0 1 10 3ZM4 15a.75.75 0 0 1 .75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 0 0 .75-.75v-1.5a.75.75 0 0 1 1.5 0v1.5A2.25 2.25 0 0 1 14.5 19.5h-9A2.25 2.25 0 0 1 3.25 17.25v-1.5A.75.75 0 0 1 4 15Z" clip-rule="evenodd" /></svg>
                Upload
            </button>
        </div>
    </div>

    @error('folder')
        <p class="mt-3 text-sm text-red-600">{{ $message }}</p>
    @enderror

    @if ($this->folders->isEmpty() && $this->documents->isEmpty())
        <div class="mt-6 flex flex-col items-center justify-center rounded-lg bg-white px-6 py-16 text-center ring-1 ring-gray-200">
            <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
            <p class="mt-3 text-sm font-medium text-gray-900">This folder is empty</p>
            <p class="text-sm text-gray-500">Upload a file or create a folder to get started.</p>
        </div>
    @else
        {{-- Folders --}}
        @if ($this->folders->isNotEmpty())
            <h2 class="mt-6 text-xs font-semibold uppercase tracking-wide text-gray-400">Folders</h2>

            {{-- Grid --}}
            <div x-show="view === 'grid'" x-cloak class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($this->folders as $folder)
                    <div wire:key="folder-grid-{{ $folder->id }}" class="relative rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                        <x-drive.folder-menu :folder="$folder">
                            <svg class="size-8 shrink-0 text-primary-600" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1">
                                    <span class="block truncate text-sm font-medium text-gray-900">{{ $folder->name }}</span>
                                    @if ($folder->isRestricted())
                                        <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" /></svg>
                                    @endif
                                </span>
                                <span class="block text-xs text-gray-500">{{ $folder->children_count }} folders &middot; {{ $folder->documents_count }} files</span>
                            </span>
                            <svg class="size-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M10 5.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 11.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 17.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z" /></svg>
                        </x-drive.folder-menu>
                    </div>
                @endforeach
            </div>

            {{-- List --}}
            <div x-show="view === 'list'" x-cloak class="mt-2 divide-y divide-gray-100 rounded-lg bg-white ring-1 ring-gray-200">
                @foreach ($this->folders as $folder)
                    <div wire:key="folder-list-{{ $folder->id }}" class="relative first:rounded-t-lg last:rounded-b-lg hover:bg-gray-50">
                        <x-drive.folder-menu :folder="$folder" class="flex w-full items-center gap-3 px-4 py-3 text-left">
                            <svg class="size-5 shrink-0 text-primary-600" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                            <span class="text-sm font-medium text-gray-900">{{ $folder->name }}</span>
                            @if ($folder->isRestricted())
                                <svg class="size-3.5 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" /></svg>
                            @endif
                            <span class="ml-auto hidden text-sm text-gray-500 sm:inline">{{ $folder->children_count }} folders &middot; {{ $folder->documents_count }} files</span>
                            <svg class="size-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M10 5.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 11.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 17.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z" /></svg>
                        </x-drive.folder-menu>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Documents --}}
        @if ($this->documents->isNotEmpty())
            <h2 class="mt-6 text-xs font-semibold uppercase tracking-wide text-gray-400">Files</h2>

            {{-- Grid --}}
            <div x-show="view === 'grid'" x-cloak class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($this->documents as $document)
                    <div wire:key="document-grid-{{ $document->id }}" class="flex flex-col gap-2 rounded-lg bg-white p-4 ring-1 ring-gray-200">
                        <div class="flex items-center gap-2 min-w-0">
                            <svg class="size-6 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                            <span class="truncate text-sm font-medium text-gray-900" title="{{ $document->original_name }}">{{ $document->original_name }}</span>
                        </div>
                        <div>
                            @if ($document->isApproved())
                                <span class="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Approved</span>
                            @elseif ($document->isRejected())
                                <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">Rejected</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">Pending approval</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-3 text-sm">
                            @can('view', $document)
                                <a href="{{ route('documents.download', $document) }}" class="font-medium text-primary-700 hover:text-primary-900">Download</a>
                            @endcan
                            @can('delete', $document)
                                <button type="button" wire:click="deleteDocument({{ $document->id }})" wire:confirm="Delete this file?" class="font-medium text-red-600 hover:text-red-800">Delete</button>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- List --}}
            <div x-show="view === 'list'" x-cloak class="mt-2 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Uploaded by</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Size</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->documents as $document)
                            <tr wire:key="document-list-{{ $document->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <span class="truncate text-sm text-gray-900" title="{{ $document->original_name }}">{{ $document->original_name }}</span>
                                    </div>
                                    @if ($document->isRejected() && $document->rejection_reason && $document->user_id === auth()->id())
                                        <p class="mt-0.5 text-xs text-red-600">Rejected: {{ $document->rejection_reason }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($document->isApproved())
                                        <span class="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Approved</span>
                                    @elseif ($document->isRejected())
                                        <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">Rejected</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">Pending approval</span>
                                    @endif
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->user->name }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ number_format($document->size / 1024, 1) }} KB</td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-3">
                                        @can('view', $document)
                                            <a href="{{ route('documents.download', $document) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
                                        @endcan
                                        @can('delete', $document)
                                            <button type="button" wire:click="deleteDocument({{ $document->id }})" wire:confirm="Delete this file?" class="text-sm font-medium text-red-600 hover:text-red-800">
                                                Delete
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- New Folder Modal --}}
    @if ($showNewFolderModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="$set('showNewFolderModal', false)">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">New folder</h2>
                <form wire:submit="createFolder" class="mt-4">
                    <x-input-label for="newFolderName" value="Folder name" />
                    <x-text-input wire:model="newFolderName" id="newFolderName" class="mt-1 block w-full" autofocus />
                    <x-input-error :messages="$errors->get('newFolderName')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="$set('showNewFolderModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Create</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Upload Modal --}}
    @if ($showUploadModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="$set('showUploadModal', false)">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Upload files</h2>
                <p class="mt-1 text-sm text-gray-500">Uploaded files require approval before others can access them.</p>

                <form wire:submit="upload" class="mt-4">
                    <input type="file" wire:model="uploads" multiple class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100" />
                    <x-input-error :messages="$errors->get('uploads.*')" class="mt-2" />

                    <div wire:loading wire:target="uploads" class="mt-2 text-sm text-gray-500">Uploading&hellip;</div>

                    @if ($uploads)
                        <ul class="mt-3 space-y-1 text-sm text-gray-600">
                            @foreach ($uploads as $file)
                                <li class="truncate">&bull; {{ $file->getClientOriginalName() }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="$set('showUploadModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button wire:loading.attr="disabled" wire:target="upload">Upload</x-primary-button>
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
                    @if ($this->managingFolder->isRestricted())
                        Only people listed below can see this folder. Approvers can approve uploads inside it.
                    @else
                        This folder is currently open to everyone. Add someone below to restrict it.
                    @endif
                </p>

                <ul class="mt-4 max-h-56 space-y-1 overflow-y-auto">
                    @forelse ($this->managingFolder->permissions as $permission)
                        <li wire:key="perm-{{ $permission->id }}" class="flex items-center justify-between rounded-md px-2 py-1.5 hover:bg-gray-50">
                            <div class="flex items-center gap-2">
                                <span class="text-sm text-gray-900">{{ $permission->user->name }}</span>
                                <span @class([
                                    'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                                    'bg-teal-50 text-teal-700 ring-teal-200' => $permission->isApprover(),
                                    'bg-gray-100 text-gray-600 ring-gray-200' => ! $permission->isApprover(),
                                ])>
                                    {{ $permission->isApprover() ? 'Approver' : 'Member' }}
                                </span>
                            </div>
                            <button type="button" wire:click="removeFolderPermission({{ $permission->id }})" class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button>
                        </li>
                    @empty
                        <li class="px-2 py-1.5 text-sm text-gray-500">No one has been assigned yet.</li>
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
                                <option value="member">Member</option>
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
                                    <option value="member">Member</option>
                                    <option value="approver">Approver</option>
                                </select>
                            </div>
                            <x-primary-button>Add</x-primary-button>
                        </form>
                    @endif
                </div>

                <div class="mt-4 text-right">
                    <button type="button" wire:click="closeFolderSettings" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif
    </div>
    </div>
