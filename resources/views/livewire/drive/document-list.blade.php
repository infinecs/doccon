<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Document list</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $show === 'obsolete' ? 'Documents taken out of use, kept on record. Only the team they belonged to and admins see them.' : 'Every approved document you can open, with its current version.' }}</p>
            </div>
            @if ($this->documents->isNotEmpty())
                <button type="button" wire:click="export" wire:loading.attr="disabled" wire:target="export" class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                    Export to Excel
                </button>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <select wire:model.live="show" aria-label="Which documents" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                @foreach ($this::FILTERS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <select wire:model.live="team" aria-label="Team" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All teams</option>
                @foreach ($this->teams as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
                <option value="none">No team</option>
            </select>
            <x-text-input wire:model.live.debounce.300ms="search" type="search" placeholder="Search code, title or file name&hellip;" class="w-72 text-sm" />
            <p class="text-sm text-gray-500">{{ $this->documents->count() }} {{ Str::plural('document', $this->documents->count()) }}</p>
        </div>

        <div class="mt-4 overflow-x-auto rounded-lg bg-white ring-1 ring-gray-200">
            @if ($this->documents->isEmpty())
                <div class="px-6 py-16 text-center">
                    <p class="text-sm font-medium text-gray-900">No documents here</p>
                    <p class="text-sm text-gray-500">{{ $search !== '' || $team !== '' || $show !== 'in-use' ? 'Try another filter.' : 'Documents appear once they\'re approved.' }}</p>
                </div>
            @else
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-2.5">Code</th>
                            <th class="px-4 py-2.5">Title</th>
                            <th class="px-4 py-2.5">Version</th>
                            <th class="px-4 py-2.5">Team</th>
                            <th class="px-4 py-2.5">Approved</th>
                            <th class="px-4 py-2.5">{{ $show === 'obsolete' ? 'Obsolete' : 'Next review' }}</th>
                            <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->page as $document)
                            <tr wire:key="doc-{{ $document->id }}" class="align-top hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 font-medium text-gray-900">{{ $document->code ?? '—' }}</td>
                                <td class="min-w-56 px-4 py-3">
                                    <button type="button" wire:click="openPreview({{ $document->id }})" class="text-left font-medium text-primary-700 hover:text-primary-900 hover:underline">{{ $document->displayTitle() }}</button>
                                    @if ($document->title)
                                        <p class="break-all text-xs text-gray-500">{{ $document->original_name }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-700">V{{ $document->version_label }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $document->folder?->teamFolder()?->team->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-700">
                                    {{ $document->approved_at?->format('M j, Y') ?? '—' }}
                                    @if ($document->approvedByName())
                                        <p class="text-xs text-gray-500">{{ $document->approvedByName() }}</p>
                                    @endif
                                </td>
                                @if ($show === 'obsolete')
                                    <td class="min-w-56 px-4 py-3 text-gray-700">
                                        {{ $document->obsolete_at->format('M j, Y') }}{{ $document->obsoletedBy ? ' by '.$document->obsoletedBy->name : '' }}
                                        <p class="whitespace-pre-line break-words text-xs text-gray-500">{{ $document->obsolete_reason }}</p>
                                        @if ($document->replacedBy && auth()->user()->can('view', $document->replacedBy))
                                            <p class="mt-1 text-xs text-gray-500">Replaced by <button type="button" wire:click="openPreview({{ $document->replaced_by_id }})" class="font-medium text-primary-700 hover:underline">{{ trim($document->replacedBy->code.' '.$document->replacedBy->displayTitle()) }}</button></p>
                                        @endif
                                    </td>
                                @else
                                    <td class="whitespace-nowrap px-4 py-3 text-gray-700">
                                        {{ $document->reviewDueAt()?->format('M j, Y') ?? '—' }}
                                        <div class="mt-0.5"><x-drive.review-status :document="$document" /></div>
                                    </td>
                                @endif
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap justify-end gap-x-3 gap-y-1 whitespace-nowrap font-medium">
                                        @if (($document->isReviewOverdue() || $document->isReviewDueSoon()) && auth()->user()->can('completeReview', $document))
                                            <button type="button" wire:click="openCompleteReview({{ $document->id }})" class="text-primary-700 hover:text-primary-900">Mark as reviewed</button>
                                        @endif
                                        @can('editDetails', $document)
                                            <button type="button" wire:click="openDocumentDetails({{ $document->id }})" class="text-primary-700 hover:text-primary-900">Edit</button>
                                        @endcan
                                        @can('makeObsolete', $document)
                                            <button type="button" wire:click="openMakeObsolete({{ $document->id }})" class="text-gray-600 hover:text-gray-800">Make obsolete</button>
                                        @endcan
                                        @can('reinstate', $document)
                                            <button type="button" wire:click="reinstateDocument({{ $document->id }})" wire:confirm="Put this document back in use? Everyone who could open it before will see it in Drive again." class="text-gray-600 hover:text-gray-800">Put back in use</button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="mt-4">{{ $this->page->links() }}</div>
    </div>

    @if ($this->previewDocument)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/80 px-4 py-8" wire:click.self="closePreview" @keydown.escape.window="$wire.closePreview()">
            <div class="flex h-[85vh] w-full max-w-4xl flex-col rounded-lg bg-white shadow-xl">
                <div class="flex shrink-0 items-center justify-between gap-4 border-b border-gray-100 px-5 py-3">
                    <h2 class="truncate text-sm font-medium text-gray-900">{{ $this->previewDocument->original_name }}</h2>
                    <div class="flex shrink-0 items-center gap-4 text-sm font-medium">
                        @unless ($this->previewDocument->isObsolete())
                            <a href="{{ route('drive.index', $this->previewDocument->folder_id ? ['folder' => $this->previewDocument->folder_id] : []) }}" wire:navigate class="text-primary-700 hover:text-primary-900">Open folder</a>
                        @endunless
                        @can('download', $this->previewDocument)
                            <a href="{{ route('documents.download', $this->previewDocument) }}" class="text-primary-700 hover:text-primary-900">Download</a>
                        @endcan
                        <button type="button" wire:click="closePreview" class="text-gray-600 hover:text-gray-800">Close</button>
                    </div>
                </div>
                <x-drive.preview-content :document="$this->previewDocument" />
            </div>
        </div>
    @endif

    @include('livewire.drive.partials.document-control')
</div>
