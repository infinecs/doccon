@php
    $overdue = $this->inUse->filter->isReviewOverdue()->count();
    $tiles = [
        ['label' => 'Waiting for approval', 'value' => $this->pending->count(), 'url' => route('drive.approvals'), 'action' => 'Open approvals'],
        ['label' => 'Reviews overdue', 'value' => $overdue, 'url' => route('documents.index', ['show' => 'overdue']), 'action' => 'See the documents'],
        ['label' => 'Not read by everyone asked', 'value' => $this->unread->count(), 'url' => '#unread', 'action' => 'See who'],
        ['label' => 'Folders without a team', 'value' => $this->foldersWithoutTeam->count(), 'url' => '#no-team', 'action' => 'Choose teams'],
    ];
@endphp

<div class="py-8">
    <div class="max-w-7xl mx-auto space-y-8 sm:px-6 lg:px-8">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Dashboard</h1>
            <p class="mt-1 text-sm text-gray-500">What needs attention across all teams.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($tiles as $tile)
                <div class="rounded-lg bg-white p-5 ring-1 ring-gray-200">
                    <p class="text-sm text-gray-500">{{ $tile['label'] }}</p>
                    <p class="mt-1 text-3xl font-semibold text-gray-900">{{ $tile['value'] }}</p>
                    @if ($tile['value'] > 0)
                        <a href="{{ $tile['url'] }}" class="mt-2 inline-block text-sm font-medium text-primary-700 hover:text-primary-900">{{ $tile['action'] }}</a>
                    @else
                        <p class="mt-2 flex items-center gap-1 text-sm text-green-700">
                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.5 7.5a1 1 0 01-1.42 0l-3.5-3.5a1 1 0 111.42-1.42l2.79 2.8 6.79-6.8a1 1 0 011.42 0Z" clip-rule="evenodd" /></svg>
                            Nothing to do
                        </p>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($this->foldersWithoutTeam->isNotEmpty())
            <section id="no-team">
                <h2 class="text-base font-semibold text-gray-900">Folders without a team</h2>
                <p class="mt-1 text-sm text-gray-500">Only admins can add or approve files in these until you choose a team. Everything inside follows it.</p>
                <ul class="mt-3 divide-y divide-gray-100 rounded-lg bg-white ring-1 ring-gray-200">
                    @foreach ($this->foldersWithoutTeam as $folder)
                        <li wire:key="folder-{{ $folder->id }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('drive.index', ['folder' => $folder->id]) }}" wire:navigate class="text-sm font-medium text-primary-700 hover:underline">{{ $folder->name }}</a>
                                <p class="text-xs text-gray-500">{{ $folder->children_count }} folders &middot; {{ $folder->documents_count }} files</p>
                            </div>
                            <form wire:submit="assignTeam({{ $folder->id }})" class="flex items-center gap-2">
                                <select wire:model="folderTeam.{{ $folder->id }}" aria-label="Team for {{ $folder->name }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">Choose a team&hellip;</option>
                                    @foreach ($this->teams as $team)
                                        <option value="{{ $team->id }}">{{ $team->name }}</option>
                                    @endforeach
                                </select>
                                <x-primary-button>Save</x-primary-button>
                                <x-input-error :messages="$errors->get('folderTeam.'.$folder->id)" />
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section>
            <h2 class="text-base font-semibold text-gray-900">By team</h2>
            <div class="mt-3 overflow-x-auto rounded-lg bg-white ring-1 ring-gray-200">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Team</th>
                            <th class="px-4 py-2.5 text-right">In use</th>
                            <th class="px-4 py-2.5 text-right">Waiting for approval</th>
                            <th class="px-4 py-2.5 text-right">Reviews overdue</th>
                            <th class="px-4 py-2.5 text-right">Due in 30 days</th>
                            <th class="px-4 py-2.5 text-right">Unread by members</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->rows as $row)
                            <tr wire:key="team-{{ $row['key'] }}">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $row['name'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">
                                    @if ($row['in_use'] > 0)
                                        <a href="{{ route('documents.index', ['team' => $row['key']]) }}" wire:navigate class="text-primary-700 hover:underline">{{ $row['in_use'] }}</a>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['pending'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">
                                    @if ($row['overdue'] > 0)
                                        <a href="{{ route('documents.index', ['show' => 'overdue', 'team' => $row['key']]) }}" wire:navigate class="inline-flex items-center gap-1 font-medium text-red-700 hover:underline">
                                            <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6Zm0 8a1 1 0 100-2 1 1 0 000 2Z" clip-rule="evenodd" /></svg>
                                            {{ $row['overdue'] }}
                                        </a>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['due_soon'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ $row['unread'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No teams yet. Create them on the Teams page.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-500">&ldquo;Unread by members&rdquo; counts the documents that somebody in the team was asked to read and hasn't confirmed.</p>
        </section>

        @if ($this->unread->isNotEmpty())
            <section id="unread">
                <h2 class="text-base font-semibold text-gray-900">Still to be read</h2>
                <ul class="mt-3 divide-y divide-gray-100 rounded-lg bg-white ring-1 ring-gray-200">
                    @foreach ($this->unread as $row)
                        <li wire:key="unread-{{ $row['document']->id }}" class="px-4 py-3">
                            <a href="{{ route('drive.index', $row['document']->folder_id ? ['folder' => $row['document']->folder_id] : []) }}" wire:navigate class="text-sm font-medium text-primary-700 hover:underline">{{ trim($row['document']->code.' '.$row['document']->displayTitle()) }}</a>
                            <p class="text-xs text-gray-500">{{ $row['readers']->take(10)->pluck('name')->join(', ') }}{{ $row['readers']->count() > 10 ? ' and '.($row['readers']->count() - 10).' more' : '' }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
