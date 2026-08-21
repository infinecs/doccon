<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Trash</h1>
                <p class="mt-1 text-sm text-gray-500">Deleted items are kept here for 30 days before being removed for good.</p>
            </div>
            @if (! $this->isEmpty)
                <button
                    type="button"
                    @click="$dispatch('confirm-modal', {
                        title: 'Empty trash?',
                        message: 'Permanently delete everything in the trash? This can\'t be undone.',
                        confirmLabel: 'Empty trash',
                        action: 'emptyTrash',
                        params: [],
                    })"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-red-600 ring-1 ring-gray-300 hover:bg-red-50"
                >
                    Empty trash
                </button>
            @endif
        </div>

        @if ($this->isEmpty)
            <div class="mt-6 flex flex-col items-center justify-center rounded-lg bg-white px-6 py-16 text-center ring-1 ring-gray-200">
                <svg class="size-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3M4 7h16" /></svg>
                <p class="mt-3 text-sm font-medium text-gray-900">Trash is empty</p>
                <p class="text-sm text-gray-500">Items you delete from Drive will show up here.</p>
            </div>
        @else
            <div class="mt-6 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Original location</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Deleted by</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Deleted</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->trashedFolders as $folder)
                            <tr wire:key="trashed-folder-{{ $folder->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path d="M3 6a2 2 0 0 1 2-2h4.586a1 1 0 0 1 .707.293L11.707 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6Z" /></svg>
                                        <span class="truncate text-sm text-gray-900">{{ $folder->name }}</span>
                                    </div>
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $folder->parent?->name ?? 'Drive (root)' }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $folder->deletedBy?->name ?? '—' }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell" title="{{ $folder->deleted_at->format('M j, Y g:i A') }}">{{ $folder->deleted_at->diffForHumans() }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <button type="button" wire:click="restoreFolder({{ $folder->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Restore</button>
                                        <button
                                            type="button"
                                            @click="$dispatch('confirm-modal', {
                                                title: 'Delete forever?',
                                                message: 'Permanently delete this folder? This can\'t be undone.',
                                                confirmLabel: 'Delete forever',
                                                action: 'permanentlyDeleteFolder',
                                                params: [{{ $folder->id }}],
                                            })"
                                            class="text-sm font-medium text-red-600 hover:text-red-800"
                                        >
                                            Delete forever
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach

                        @foreach ($this->trashedDocuments as $document)
                            <tr wire:key="trashed-document-{{ $document->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <span class="truncate text-sm text-gray-900" title="{{ $document->original_name }}">{{ $document->original_name }}</span>
                                    </div>
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->folder?->name ?? 'Drive (root)' }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->deletedBy?->name ?? '—' }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell" title="{{ $document->deleted_at->format('M j, Y g:i A') }}">{{ $document->deleted_at->diffForHumans() }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <button type="button" wire:click="restoreDocument({{ $document->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Restore</button>
                                        <button
                                            type="button"
                                            @click="$dispatch('confirm-modal', {
                                                title: 'Delete forever?',
                                                message: 'Permanently delete this file? This can\'t be undone.',
                                                confirmLabel: 'Delete forever',
                                                action: 'permanentlyDeleteDocument',
                                                params: [{{ $document->id }}],
                                            })"
                                            class="text-sm font-medium text-red-600 hover:text-red-800"
                                        >
                                            Delete forever
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-confirm-modal />
    </div>
</div>
