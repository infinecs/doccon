{{-- Files waiting for this person to read --}}
@if ($showToRead && $this->documentsToRead->isNotEmpty())
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeToRead">
        <div class="flex max-h-[80vh] w-full max-w-lg flex-col rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Files to read</h2>
            <p class="mt-1 text-sm text-gray-500">Open each file, then confirm that you've read it.</p>
            <x-input-error :messages="$errors->get('read')" class="mt-3" />

            <ul class="mt-4 min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto">
                @foreach ($this->documentsToRead as $document)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3" wire:key="to-read-{{ $document->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-900" title="{{ $document->original_name }}">{{ $document->original_name }}</p>
                            <p class="truncate text-xs text-gray-500">Version {{ $document->version_label }} &middot; {{ $document->folder->name ?? 'Drive' }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-4">
                            @if ($document->isPreviewable() || auth()->user()->cannot('download', $document))
                                <button type="button" wire:click="openPreview({{ $document->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Open</button>
                            @else
                                <a href="{{ route('documents.download', $document) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
                            @endif
                            <button type="button" wire:click="confirmRead({{ $document->id }})" class="text-sm font-medium text-green-700 hover:text-green-900">I have read this</button>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 flex shrink-0 justify-end border-t border-gray-100 pt-4">
                <button type="button" wire:click="closeToRead" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
            </div>
        </div>
    </div>
@endif

{{-- Who has to read a file, for its owner --}}
@if ($this->readersDocument)
    @php
        $readers = $this->readers;
        $confirmedCount = $readers->whereNotNull('confirmed_at')->count();
        $canRemind = $readers->contains(fn ($reader) => $reader['confirmed_at'] === null && $reader['has_access']);
    @endphp
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeReaders">
        <div class="flex max-h-[85vh] w-full max-w-lg flex-col rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Ask people to read</h2>
            <p class="mt-1 truncate text-sm font-medium text-gray-700" title="{{ $this->readersDocument->original_name }}">{{ $this->readersDocument->original_name }}</p>
            <p class="mt-1 text-sm text-gray-500">They're told to open version {{ $this->readersDocument->version_label }} and confirm they've read it. They're asked again for each new version.</p>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <form wire:submit="addReaderTeam">
                    <x-input-label for="newReaderTeamId" value="Team" />
                    <div class="mt-1 flex gap-2">
                        <select wire:model="newReaderTeamId" id="newReaderTeamId" class="block w-full min-w-0 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Choose&hellip;</option>
                            @foreach ($this->allTeams as $team)
                                <option value="{{ $team->id }}">{{ $team->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="shrink-0 rounded-md bg-primary-700 px-3 text-sm font-medium text-white hover:bg-primary-600">Ask</button>
                    </div>
                    <x-input-error :messages="$errors->get('newReaderTeamId')" class="mt-1" />
                </form>
                <form wire:submit="addReader">
                    <x-input-label for="newReaderUserId" value="Person" />
                    <div class="mt-1 flex gap-2">
                        <select wire:model="newReaderUserId" id="newReaderUserId" class="block w-full min-w-0 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Choose&hellip;</option>
                            @foreach ($this->allUsers as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="shrink-0 rounded-md bg-primary-700 px-3 text-sm font-medium text-white hover:bg-primary-600">Ask</button>
                    </div>
                    <x-input-error :messages="$errors->get('newReaderUserId')" class="mt-1" />
                </form>
            </div>

            @if ($readersNotice !== '')
                <p class="mt-3 text-sm text-green-700">{{ $readersNotice }}</p>
            @endif

            @if ($this->readRequests->isNotEmpty())
                <div class="mt-4 flex flex-wrap gap-1.5">
                    @foreach ($this->readRequests as $request)
                        <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 py-0.5 pl-2.5 pr-1 text-xs font-medium text-gray-700" wire:key="read-request-{{ $request->id }}">
                            {{ $request->team ? $request->team->name.' (team)' : $request->user?->name }}
                            <button type="button" wire:click="removeReadRequest({{ $request->id }})" title="Stop asking" aria-label="Stop asking" class="rounded-full p-0.5 text-gray-400 hover:text-red-600">
                                <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </button>
                        </span>
                    @endforeach
                </div>

                <p class="mt-4 border-t border-gray-100 pt-4 text-sm font-medium text-gray-900">{{ $confirmedCount }} of {{ $readers->count() }} confirmed</p>
                <ul class="mt-2 min-h-0 flex-1 space-y-2 overflow-y-auto">
                    @foreach ($readers as $reader)
                        <li class="flex items-center justify-between gap-3 text-sm" wire:key="reader-{{ $reader['user']->id }}">
                            <span class="min-w-0 truncate text-gray-900">{{ $reader['user']->name }}</span>
                            @if ($reader['confirmed_at'])
                                <span class="shrink-0 text-green-700" title="{{ $reader['confirmed_at']->format('M j, Y g:i A') }}">Confirmed {{ $reader['confirmed_at']->format('M j, Y') }}</span>
                            @elseif ($reader['has_access'])
                                <span class="shrink-0 text-amber-700">Not yet</span>
                            @else
                                <span class="shrink-0 text-red-600">No access to this file</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="mt-4 flex shrink-0 items-center justify-between border-t border-gray-100 pt-4">
                <div>
                    @if ($canRemind)
                        <button type="button" wire:click="remindReaders" class="text-sm font-medium text-primary-700 hover:text-primary-900">Remind those who haven't</button>
                    @endif
                </div>
                <button type="button" wire:click="closeReaders" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
            </div>
        </div>
    </div>
@endif
