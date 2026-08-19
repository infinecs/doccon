<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Teams</h1>
            <p class="mt-1 text-sm text-gray-500">Group people together to assign them to folders in one go.</p>
        </div>
        <button type="button" wire:click="$set('showCreateModal', true)" class="inline-flex items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
            New Team
        </button>
    </div>

    @if ($this->teams->isEmpty())
        <div class="mt-6 flex flex-col items-center justify-center rounded-lg bg-white px-6 py-16 text-center ring-1 ring-gray-200">
            <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path d="M9 12a4 4 0 100-8 4 4 0 000 8zM17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-8.13a4 4 0 110 8 4 4 0 010-8z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <p class="mt-3 text-sm font-medium text-gray-900">No teams yet</p>
            <p class="text-sm text-gray-500">Create a team to start grouping people together.</p>
        </div>
    @else
        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->teams as $team)
                <div wire:key="team-{{ $team->id }}" class="rounded-lg bg-white p-5 ring-1 ring-gray-200">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">{{ $team->name }}</h3>
                            <p class="text-xs text-gray-500">{{ $team->members_count }} {{ Str::plural('member', $team->members_count) }} &middot; created by {{ $team->creator->name }}</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="button" wire:click="manage({{ $team->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Manage members</button>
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
                <form wire:submit="createTeam" class="mt-4">
                    <x-input-label for="newTeamName" value="Team name" />
                    <x-text-input wire:model="newTeamName" id="newTeamName" class="mt-1 block w-full" autofocus />
                    <x-input-error :messages="$errors->get('newTeamName')" class="mt-2" />

                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>Create</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Manage Members Modal --}}
    @if ($this->managingTeam)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeManage">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-medium text-gray-900">{{ $this->managingTeam->name }}</h2>
                    <button type="button" wire:click="deleteTeam({{ $this->managingTeam->id }})" wire:confirm="Delete this team? This cannot be undone." class="text-sm font-medium text-red-600 hover:text-red-800">Delete team</button>
                </div>

                <ul class="mt-4 max-h-64 space-y-1 overflow-y-auto">
                    @forelse ($this->managingTeam->members as $member)
                        <li wire:key="member-{{ $member->id }}" class="flex items-center justify-between rounded-md px-2 py-1.5 hover:bg-gray-50">
                            <div>
                                <p class="text-sm text-gray-900">{{ $member->name }}</p>
                                <p class="text-xs text-gray-500">{{ $member->email }}</p>
                            </div>
                            <button type="button" wire:click="removeMember({{ $member->id }})" class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button>
                        </li>
                    @empty
                        <li class="px-2 py-1.5 text-sm text-gray-500">No members yet.</li>
                    @endforelse
                </ul>

                <form wire:submit="addMember" class="mt-4 flex items-end gap-2 border-t border-gray-100 pt-4">
                    <div class="flex-1">
                        <x-input-label for="newMemberId" value="Add person" />
                        <select wire:model="newMemberId" id="newMemberId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            <option value="">Select a person&hellip;</option>
                            @foreach ($this->allUsers as $candidate)
                                <option value="{{ $candidate->id }}">{{ $candidate->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-primary-button>Add</x-primary-button>
                </form>

                <div class="mt-4 text-right">
                    <button type="button" wire:click="closeManage" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Close</button>
                </div>
            </div>
        </div>
    @endif
</div>
