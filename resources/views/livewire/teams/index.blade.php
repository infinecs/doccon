<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Teams</h1>
            <p class="mt-1 text-sm text-gray-500">Each team is a department. Members can upload to their team's folders, and its approvers approve them. Someone can be in several teams.</p>
        </div>
        <div class="flex items-center gap-2">
            <x-text-input wire:model.live.debounce.300ms="teamSearch" placeholder="Search teams&hellip;" class="block w-48" />
            @can('create', App\Models\Team::class)
            <button type="button" wire:click="$set('showCreateModal', true)" class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
                New Team
            </button>
            @endcan
        </div>
    </div>

    @if ($this->teams->isEmpty())
        <div class="mt-6 flex flex-col items-center justify-center rounded-lg bg-white px-6 py-16 text-center ring-1 ring-gray-200">
            <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path d="M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <p class="mt-3 text-sm font-medium text-gray-900">
                {{ $teamSearch !== '' ? 'No teams match your search' : 'No teams yet' }}
            </p>
            <p class="text-sm text-gray-500">{{ auth()->user()->isAdmin() ? 'Create a team for each department.' : 'An admin can create teams and add you to them.' }}</p>
        </div>
    @else
        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->teams as $team)
                <div wire:key="team-{{ $team->id }}" class="flex flex-col rounded-lg bg-white p-5 ring-1 ring-gray-200">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-sm font-semibold text-gray-900">{{ $team->name }}</h3>
                        @if ($team->is_owner)
                            <span class="inline-flex shrink-0 items-center rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-200">Owner</span>
                        @endif
                    </div>

                    @if ($team->description)
                        <p class="mt-1 line-clamp-2 text-xs text-gray-500">{{ $team->description }}</p>
                    @endif

                    <p class="mt-2 text-xs text-gray-500">
                        {{ $team->members_count }} {{ Str::plural('member', $team->members_count) }}
                        &middot;
                        {{ $team->creator ? 'owned by '.$team->creator->name : 'no owner assigned' }}
                    </p>

                    <div class="mt-4 flex items-center gap-3">
                        @if ($team->can_manage)
                            <button type="button" wire:click="manage({{ $team->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Manage</button>
                        @elseif ($team->is_member)
                            <button
                                type="button"
                                @click="$dispatch('confirm-modal', {
                                    title: 'Leave team?',
                                    message: 'Leave {{ $team->name }}? You will lose any folder access granted through this team.',
                                    confirmLabel: 'Leave',
                                    action: 'leaveTeam',
                                    params: [{{ $team->id }}],
                                })"
                                class="text-sm font-medium text-gray-600 hover:text-gray-800"
                            >
                                Leave team
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    </div>

    {{-- Create Team Modal --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="$set('showCreateModal', false)">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">New team</h2>
                <form wire:submit="createTeam" class="mt-4 space-y-4">
                    <div>
                        <x-input-label for="newTeamName" value="Team name" />
                        <x-text-input wire:model="newTeamName" id="newTeamName" class="mt-1 block w-full" autofocus />
                        <x-input-error :messages="$errors->get('newTeamName')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="newTeamDescription" value="Description (optional)" />
                        <textarea wire:model="newTeamDescription" id="newTeamDescription" rows="2" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"></textarea>
                        <x-input-error :messages="$errors->get('newTeamDescription')" class="mt-2" />
                    </div>

                    <div class="flex justify-end gap-3">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Create</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Edit Team Modal --}}
    @if ($editingTeamId)
        <div class="fixed inset-0 z-[55] flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeEditTeam">
            <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Edit team</h2>
                <form wire:submit="updateTeam" class="mt-4 space-y-4">
                    <div>
                        <x-input-label for="editTeamName" value="Team name" />
                        <x-text-input wire:model="editTeamName" id="editTeamName" class="mt-1 block w-full" autofocus />
                        <x-input-error :messages="$errors->get('editTeamName')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="editTeamDescription" value="Description (optional)" />
                        <textarea wire:model="editTeamDescription" id="editTeamDescription" rows="2" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"></textarea>
                        <x-input-error :messages="$errors->get('editTeamDescription')" class="mt-2" />
                    </div>

                    <div class="flex justify-end gap-3">
                        <button type="button" wire:click="closeEditTeam" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Manage Team Modal --}}
    @if ($this->managingTeam)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeManage">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-medium text-gray-900">{{ $this->managingTeam->name }}</h2>
                        @if ($this->managingTeam->description)
                            <p class="mt-0.5 text-sm text-gray-500">{{ $this->managingTeam->description }}</p>
                        @endif
                        <p class="mt-0.5 text-xs text-gray-400">
                            {{ $this->managingTeam->creator ? 'Owned by '.$this->managingTeam->creator->name : 'No owner assigned' }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <button type="button" wire:click="openEditTeam({{ $this->managingTeam->id }})" class="text-sm font-medium text-gray-600 hover:text-gray-800">Edit</button>
                        <button
                            type="button"
                            @click="$dispatch('confirm-modal', {
                                title: 'Delete team?',
                                message: @js($this->managingTeamFolderPermissions->isNotEmpty()
                                    ? 'This team currently has access to '.$this->managingTeamFolderPermissions->count().' folder(s). Deleting it will revoke that access immediately. This can\'t be undone.'
                                    : 'Delete this team? This can\'t be undone.'),
                                confirmLabel: 'Delete',
                                action: 'deleteTeam',
                                params: [{{ $this->managingTeam->id }}],
                            })"
                            class="text-sm font-medium text-red-600 hover:text-red-800"
                        >
                            Delete team
                        </button>
                    </div>
                </div>

                @if ($this->managingTeamFolderPermissions->isNotEmpty())
                    <div class="mt-4 rounded-md bg-gray-50 p-3">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Folder access</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($this->managingTeamFolderPermissions as $permission)
                                <li class="flex items-center justify-between text-sm">
                                    <span class="text-gray-700">{{ $permission->folder->name }}</span>
                                    <span class="text-xs text-gray-500">{{ $permission->label() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <x-input-error :messages="$errors->get('member')" class="mt-3" />

                <p class="mt-4 text-xs font-medium uppercase tracking-wide text-gray-400">Members</p>
                <ul class="mt-2 max-h-48 space-y-1 overflow-y-auto">
                    @forelse ($this->managingTeam->members as $member)
                        <li wire:key="member-{{ $member->id }}" class="flex items-center justify-between rounded-md px-2 py-1.5 hover:bg-gray-50">
                            <div class="flex items-center gap-2">
                                <p class="text-sm text-gray-900">{{ $member->name }}</p>
                                @if ($member->id === $this->managingTeam->created_by)
                                    <span class="inline-flex items-center rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 ring-1 ring-inset ring-primary-200">Owner</span>
                                @endif
                                <p class="text-xs text-gray-500">{{ $member->email }}</p>
                            </div>
                            @if ($member->id !== $this->managingTeam->created_by)
                                <button type="button" wire:click="removeMember({{ $member->id }})" class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button>
                            @endif
                        </li>
                    @empty
                        <li class="px-2 py-1.5 text-sm text-gray-500">No members yet.</li>
                    @endforelse
                </ul>

                <div class="mt-4 border-t border-gray-100 pt-4" x-data="{ open: false }">
                    <button type="button" @click="open = ! open" class="text-sm font-medium text-primary-700 hover:text-primary-900">
                        <span x-show="! open">Add member&hellip;</span>
                        <span x-show="open" x-cloak>Add member</span>
                    </button>

                    <div x-show="open" x-cloak class="mt-2">
                        <x-text-input wire:model.live.debounce.300ms="memberSearch" placeholder="Search by name or email&hellip;" class="block w-full" />
                        <ul class="mt-2 max-h-40 space-y-1 overflow-y-auto">
                            @forelse ($this->memberCandidates as $candidate)
                                <li wire:key="candidate-{{ $candidate->id }}">
                                    <button type="button" wire:click="addMember({{ $candidate->id }})" class="flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left hover:bg-gray-50">
                                        <span>
                                            <span class="block text-sm text-gray-900">{{ $candidate->name }}</span>
                                            <span class="block text-xs text-gray-500">{{ $candidate->email }}</span>
                                        </span>
                                        <span class="text-xs font-medium text-primary-700">Add</span>
                                    </button>
                                </li>
                            @empty
                                <li class="px-2 py-1.5 text-sm text-gray-500">No matching people.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>

                @if ($this->transferCandidates->isNotEmpty())
                    <div class="mt-4 border-t border-gray-100 pt-4" x-data="{ open: false, target: '' }">
                        <button type="button" @click="open = ! open" class="text-sm font-medium text-gray-600 hover:text-gray-800">Transfer ownership&hellip;</button>

                        <div x-show="open" x-cloak class="mt-2 flex items-end gap-2">
                            <div class="flex-1">
                                <select x-model="target" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">Select a member&hellip;</option>
                                    @foreach ($this->transferCandidates as $candidate)
                                        <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button
                                type="button"
                                x-bind:disabled="target === ''"
                                @click="
                                    $dispatch('confirm-modal', {
                                        title: 'Transfer ownership?',
                                        message: 'This person will become the new owner of this team.',
                                        confirmLabel: 'Transfer',
                                        action: 'transferOwnership',
                                        params: [parseInt(target)],
                                    });
                                    open = false;
                                "
                                class="rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-50"
                            >
                                Transfer
                            </button>
                        </div>
                    </div>
                @endif

                <div class="mt-4 text-right">
                    <button type="button" wire:click="closeManage" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif

    <x-confirm-modal />
</div>
