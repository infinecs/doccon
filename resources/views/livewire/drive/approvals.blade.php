<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
    <h1 class="text-xl font-semibold text-gray-900">Approvals</h1>
    <p class="mt-1 text-sm text-gray-500">Review and approve or reject files waiting for approval.</p>

    <div class="mt-6 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
        @if ($this->pending->isEmpty())
            <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25c-5.385 0-9.75 4.365-9.75 9.75s4.365 9.75 9.75 9.75 9.75-4.365 9.75-9.75S17.385 2.25 12 2.25Zm3.03 6.53a.75.75 0 0 0-1.06-1.06l-4.72 4.72-1.72-1.72a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.06 0l5.25-5.25Z" clip-rule="evenodd" /></svg>
                <p class="mt-3 text-sm font-medium text-gray-900">Nothing to review</p>
                <p class="text-sm text-gray-500">All uploads have been reviewed.</p>
            </div>
        @else
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">File</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Location</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Uploaded by</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Date</th>
                        <th class="px-4 py-2.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($this->pending as $document)
                        <tr wire:key="pending-{{ $document->id }}">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2 min-w-0">
                                    <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                    <span class="truncate text-sm text-gray-900">{{ $document->original_name }}</span>
                                </div>
                            </td>
                            <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->folder?->name ?? 'Drive root' }}</td>
                            <td class="px-4 py-3 text-sm text-gray-500">{{ $document->user->name }}</td>
                            <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->created_at->format('d M Y, H:i') }}</td>
                            <td class="px-4 py-3">
                                @if ($document->user_id === auth()->id())
                                    <span class="text-xs text-gray-400">Awaiting another approver</span>
                                @else
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('documents.download', $document) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">View</a>
                                        <button type="button" wire:click="approve({{ $document->id }})" class="text-sm font-medium text-green-700 hover:text-green-900">Approve</button>
                                        <button type="button" wire:click="startReject({{ $document->id }})" class="text-sm font-medium text-red-600 hover:text-red-800">Reject</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($reviewingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="cancelReject">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Reject file</h2>
                <p class="mt-1 text-sm text-gray-500">Let the uploader know why this file was rejected.</p>

                <form wire:submit="reject" class="mt-4">
                    <x-input-label for="rejectionReason" value="Reason" />
                    <textarea wire:model="rejectionReason" id="rejectionReason" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"></textarea>
                    <x-input-error :messages="$errors->get('rejectionReason')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="cancelReject" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <button type="submit" class="inline-flex items-center rounded-md bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Reject</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>
    </div>
