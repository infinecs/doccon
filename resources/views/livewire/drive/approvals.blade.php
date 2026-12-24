<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Approvals</h1>
            <p class="mt-1 text-sm text-gray-500">Review and approve or reject files waiting for approval.</p>
        </div>
        <div class="shrink-0">
            @if ($this->myDelegation)
                <div class="flex items-center gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-inset ring-amber-200">
                    <span>Delegated to <span class="font-medium">{{ $this->myDelegation->delegate->name }}</span>{{ $this->myDelegation->expires_at ? ' until '.$this->myDelegation->expires_at->format('M j, Y') : '' }}</span>
                    <button type="button" wire:click="revokeDelegate" wire:confirm="Revoke this delegation?" class="font-medium text-amber-900 underline hover:text-amber-950">Revoke</button>
                </div>
            @else
                <button type="button" wire:click="openDelegateModal" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>
                    Delegate approvals&hellip;
                </button>
            @endif
        </div>
    </div>

    {{-- Delegate Modal --}}
    @if ($showDelegateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeDelegateModal">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Delegate approvals</h2>
                <p class="mt-1 text-sm text-gray-500">While active, this person can approve and reject on your behalf.</p>

                <form wire:submit="setDelegate" class="mt-4 space-y-3">
                    <div>
                        <x-input-label for="delegateUserId" value="Delegate to" />
                        <select wire:model="delegateUserId" id="delegateUserId" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Choose a person&hellip;</option>
                            @foreach ($this->delegateCandidates as $candidate)
                                <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('delegateUserId')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="delegateExpiresAt" value="Ends (optional)" />
                        <input wire:model="delegateExpiresAt" id="delegateExpiresAt" type="datetime-local" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <x-input-error :messages="$errors->get('delegateExpiresAt')" class="mt-1" />
                        <p class="mt-1 text-xs text-gray-500">Leave blank for an indefinite delegation you revoke manually.</p>
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" wire:click="closeDelegateModal" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Delegate</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="mt-4 border-b border-gray-200">
        <nav class="-mb-px flex gap-6">
            <button
                type="button"
                wire:click="switchTab('pending')"
                @class([
                    'border-b-2 px-1 py-2.5 text-sm font-medium',
                    'border-primary-600 text-primary-700' => $tab === 'pending',
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' => $tab !== 'pending',
                ])
            >
                Pending
                @if ($this->pendingBase->isNotEmpty())
                    <span class="ml-1 rounded-full bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600">{{ $this->pendingBase->count() }}</span>
                @endif
            </button>
            <button
                type="button"
                wire:click="switchTab('history')"
                @class([
                    'border-b-2 px-1 py-2.5 text-sm font-medium',
                    'border-primary-600 text-primary-700' => $tab === 'history',
                    'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' => $tab !== 'history',
                ])
            >
                History
            </button>
        </nav>
    </div>

    @if ($tab === 'pending')
        {{-- Filters --}}
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <select wire:model.live="filterFolderId" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All folders</option>
                @foreach ($this->pendingFilterFolders as $folder)
                    <option value="{{ $folder->id }}">{{ $folder->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterUploaderId" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All uploaders</option>
                @foreach ($this->pendingFilterUploaders as $uploader)
                    <option value="{{ $uploader->id }}">{{ $uploader->name }}</option>
                @endforeach
            </select>
            <button
                type="button"
                wire:click="$set('sortDirection', '{{ $sortDirection === 'asc' ? 'desc' : 'asc' }}')"
                class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50"
            >
                <svg class="size-3.5 text-gray-400 {{ $sortDirection === 'desc' ? 'rotate-180' : '' }}" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 01-1.06.02L10 9.06l-3.71 3.75a.75.75 0 11-1.08-1.04l4.25-4.5a.75.75 0 011.08 0l4.25 4.5a.75.75 0 01-.02 1.06z" clip-rule="evenodd" /></svg>
                {{ $sortDirection === 'asc' ? 'Oldest first' : 'Newest first' }}
            </button>
            @if ($filterFolderId !== '' || $filterUploaderId !== '')
                <button type="button" wire:click="$set('filterFolderId', ''); $set('filterUploaderId', '')" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                    Clear filters
                </button>
            @endif
        </div>

        @error('review')
            <p class="mt-4 rounded-md bg-amber-50 px-4 py-2 text-sm text-amber-800 ring-1 ring-inset ring-amber-200">{{ $message }}</p>
        @enderror

        @if (count($selected) > 0)
            <div class="mt-4 flex items-center justify-between rounded-md bg-primary-50 px-4 py-2 ring-1 ring-primary-200">
                <p class="text-sm font-medium text-primary-700">{{ count($selected) }} selected</p>
                <div class="flex items-center gap-4">
                    <button type="button" wire:click="bulkApprove" class="text-sm font-medium text-green-700 hover:text-green-900">Approve selected</button>
                    <button type="button" wire:click="startBulkReject" class="text-sm font-medium text-red-600 hover:text-red-800">Reject selected</button>
                    <button type="button" wire:click="clearSelection" class="text-sm font-medium text-gray-600 hover:text-gray-800">Clear selection</button>
                </div>
            </div>
        @endif

        <div class="mt-4 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
            @if ($this->pending->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                    <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M12 2.25c-5.385 0-9.75 4.365-9.75 9.75s4.365 9.75 9.75 9.75 9.75-4.365 9.75-9.75S17.385 2.25 12 2.25Zm3.03 6.53a.75.75 0 0 0-1.06-1.06l-4.72 4.72-1.72-1.72a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.06 0l5.25-5.25Z" clip-rule="evenodd" /></svg>
                    <p class="mt-3 text-sm font-medium text-gray-900">{{ $this->pendingBase->isEmpty() ? 'Nothing to review' : 'No matches' }}</p>
                    <p class="text-sm text-gray-500">{{ $this->pendingBase->isEmpty() ? 'All uploads have been reviewed.' : 'Try clearing your filters.' }}</p>
                </div>
            @else
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="w-10 px-4 py-2.5">
                                <input
                                    type="checkbox"
                                    wire:click="toggleSelectAll"
                                    @checked(count($selected) > 0 && count($selected) >= count($this->selectablePendingIds))
                                    class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                >
                            </th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">File</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Location</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Uploaded by</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Date</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->pending as $document)
                            @php
                                $submittedAt = $document->submittedAt();
                                $isAging = $submittedAt->diffInHours(now()) >= \App\Livewire\Drive\Approvals::AGING_HOURS;
                                $canReview = auth()->user()->can('review', $document);
                            @endphp
                            <tr wire:key="pending-{{ $document->id }}" @class(['bg-amber-50/40' => $isAging])>
                                <td class="px-4 py-3">
                                    @if ($canReview)
                                        <input type="checkbox" wire:model.live="selected" value="{{ $document->id }}" class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <span class="truncate text-sm text-gray-900">{{ $document->original_name }}</span>
                                        @if ($isAging)
                                            <span class="inline-flex shrink-0 items-center rounded-full bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800" title="Pending {{ \App\Livewire\Drive\Approvals::AGING_HOURS }}+ hours">
                                                Aging
                                            </span>
                                        @endif
                                    </div>
                                    @if ($document->pendingVersion)
                                        <p class="mt-0.5 pl-7 text-xs text-gray-500">
                                            New version {{ $document->pendingVersion->version_label }} &middot; replaces
                                            <a href="{{ route('documents.download', $document) }}" class="font-medium text-primary-700 hover:text-primary-900">version {{ $document->version_label }}</a>
                                        </p>
                                    @elseif ($document->current_version > 1)
                                        <p class="mt-0.5 pl-7 text-xs text-gray-500">Version {{ $document->version_label }}</p>
                                    @endif
                                    @php $submitted = $document->pendingVersion ?? $document; @endphp
                                    <x-drive.change-notes :type="$submitted->change_type" :notes="$submitted->change_notes" class="mt-1 pl-7" />
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $document->folder?->name ?? 'Drive root' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ $document->submitter()->name }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell" title="{{ $submittedAt->format('M j, Y g:i A') }}">{{ $submittedAt->diffForHumans() }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <button type="button" wire:click="openPreview({{ $document->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Preview</button>
                                        @if (! $canReview)
                                            <span class="text-xs text-gray-400">Awaiting another approver</span>
                                        @else
                                            <button type="button" wire:click="approve({{ $document->id }})" class="text-sm font-medium text-green-700 hover:text-green-900">Approve</button>
                                            <button type="button" wire:click="startReject({{ $document->id }})" class="text-sm font-medium text-red-600 hover:text-red-800">Reject</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @else
        {{-- History tab --}}
        <div class="mt-4 flex flex-wrap items-center gap-3">
            <select wire:model.live="filterFolderId" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All folders</option>
                @foreach ($this->historyFilterFolders as $folder)
                    <option value="{{ $folder->id }}">{{ $folder->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterUploaderId" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All uploaders</option>
                @foreach ($this->historyFilterUploaders as $uploader)
                    <option value="{{ $uploader->id }}">{{ $uploader->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="filterDecision" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">Approved &amp; rejected</option>
                <option value="approved">Approved only</option>
                <option value="rejected">Rejected only</option>
            </select>
            @if ($filterFolderId !== '' || $filterUploaderId !== '' || $filterDecision !== '')
                <button type="button" wire:click="$set('filterFolderId', ''); $set('filterUploaderId', ''); $set('filterDecision', '')" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                    Clear filters
                </button>
            @endif
            @if ($this->history->isNotEmpty())
                <button type="button" wire:click="exportHistoryCsv" class="ml-auto inline-flex shrink-0 items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                    Export CSV
                </button>
            @endif
        </div>

        <div class="mt-4 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
            @if ($this->history->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                    <svg class="size-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <p class="mt-3 text-sm font-medium text-gray-900">{{ $this->historyBase->isEmpty() ? 'No decisions yet' : 'No matches' }}</p>
                    <p class="text-sm text-gray-500">{{ $this->historyBase->isEmpty() ? 'Approved and rejected files will show up here.' : 'Try clearing your filters.' }}</p>
                </div>
            @else
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">File</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Decision</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Location</th>
                            <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Uploaded by</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Reviewed by</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">When</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->history as $review)
                            <tr wire:key="review-{{ $review->id }}">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                        <span class="truncate text-sm text-gray-900">{{ $review->document_name }}</span>
                                        @if ($review->version_number > 1)
                                            <span class="shrink-0 text-xs text-gray-500">Version {{ $review->version_label }}</span>
                                        @endif
                                    </div>
                                    @if (! $review->isApproved() && $review->reason)
                                        <p class="mt-0.5 pl-7 text-xs text-gray-500">Reason: {{ $review->reason }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($review->isApproved())
                                        <span class="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Approved</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">Rejected</span>
                                    @endif
                                </td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $review->folder?->name ?? 'Drive root' }}</td>
                                <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $review->uploader->name ?? 'Deleted user' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500">{{ $review->reviewer->name ?? 'Deleted user' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-500" title="{{ $review->created_at->format('M j, Y g:i A') }}">{{ $review->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    {{-- Preview Modal --}}
    @if ($preview = $this->previewDocument)
        @php $previewVersion = $preview->pendingVersion; @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/80 px-4 py-8" wire:click.self="closePreview" wire:keydown.escape.window="closePreview">
            <div class="flex h-[85vh] w-full max-w-4xl flex-col rounded-lg bg-white shadow-xl">
                <div class="flex shrink-0 items-center justify-between gap-4 border-b border-gray-100 px-5 py-3">
                    <div class="min-w-0">
                        <h2 class="truncate text-sm font-medium text-gray-900">{{ $preview->original_name }}</h2>
                        <p class="text-xs text-gray-500">Version {{ $preview->versionLabelAwaitingReview() }} &middot; {{ $preview->submitter()->name }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-4">
                        <a href="{{ $previewVersion ? route('documents.versions.download', [$preview, $previewVersion]) : route('documents.download', $preview) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
                        <button type="button" wire:click="closePreview" class="text-gray-400 hover:text-gray-600" aria-label="Close preview">
                            <svg class="size-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
                    </div>
                </div>

                <x-drive.change-notes :type="($previewVersion ?? $preview)->change_type" :notes="($previewVersion ?? $preview)->change_notes" class="max-h-28 shrink-0 overflow-y-auto border-b border-gray-100 px-5 py-3" />

                <x-drive.preview-content :document="$preview" :version="$previewVersion" />

                @can('review', $preview)
                    <div class="flex shrink-0 items-center justify-end gap-3 border-t border-gray-100 px-5 py-3">
                        <button type="button" wire:click="startReject({{ $preview->id }})" class="rounded-md px-4 py-2 text-sm font-medium text-red-600 hover:bg-gray-100">Reject</button>
                        <x-primary-button type="button" wire:click="approve({{ $preview->id }})" wire:loading.attr="disabled" wire:target="approve">Approve</x-primary-button>
                    </div>
                @endcan
            </div>
        </div>
    @endif

    @if ($showBulkRejectModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="cancelBulkReject">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Reject {{ count($selected) }} file(s)</h2>
                <p class="mt-1 text-sm text-gray-500">This reason will be applied to every selected file.</p>

                <form wire:submit="bulkReject" class="mt-4">
                    <x-input-label for="bulkRejectionReason" value="Reason" />
                    <textarea wire:model="bulkRejectionReason" id="bulkRejectionReason" rows="3" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"></textarea>
                    <x-input-error :messages="$errors->get('bulkRejectionReason')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="cancelBulkReject" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <button type="submit" class="inline-flex items-center rounded-md bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500">Reject all</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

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
