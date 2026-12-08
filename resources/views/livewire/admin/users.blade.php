<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Users</h1>
            <p class="mt-1 text-sm text-gray-500">Manage accounts and roles.</p>
        </div>
        @can('create', App\Models\User::class)
            <button type="button" wire:click="openCreate" class="inline-flex items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
                New User
            </button>
        @endcan
    </div>

    @if (count($selected) > 0)
        <div class="mt-4 flex items-center justify-between rounded-md bg-primary-50 px-4 py-2 ring-1 ring-primary-200">
            <p class="text-sm font-medium text-primary-700">{{ count($selected) }} selected</p>
            <div class="flex items-center gap-4">
                <button type="button" wire:click="bulkSuspend" class="text-sm font-medium text-amber-700 hover:text-amber-900">Suspend</button>
                <button type="button" wire:click="bulkReactivate" class="text-sm font-medium text-green-700 hover:text-green-900">Reactivate</button>
                <button
                    type="button"
                    @click="$dispatch('confirm-modal', {
                        title: 'Delete selected users?',
                        message: 'Delete {{ count($selected) }} user(s)? Their folders and files will be moved to your account. This can\'t be undone.',
                        confirmLabel: 'Delete',
                        action: 'bulkDelete',
                        params: [],
                    })"
                    class="text-sm font-medium text-red-600 hover:text-red-800"
                >
                    Delete
                </button>
                <button type="button" wire:click="clearSelection" class="text-sm font-medium text-gray-600 hover:text-gray-800">Clear selection</button>
            </div>
        </div>
    @endif

    <div class="mt-4 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="w-10 px-4 py-2.5">
                        <input
                            type="checkbox"
                            wire:click="toggleSelectAll"
                            @checked(count($selected) > 0 && count($selected) >= count($this->selectableIds))
                            class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                        >
                    </th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                    <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 sm:table-cell">Email</th>
                    <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Role</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($this->users as $user)
                    <tr wire:key="user-{{ $user->id }}" @class(['bg-gray-50/60' => $user->isSuspended()])>
                        <td class="px-4 py-3">
                            @can('suspend', $user)
                                <input type="checkbox" wire:model.live="selected" value="{{ $user->id }}" class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            @endcan
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-sm font-medium text-gray-900">{{ $user->name }}</div>
                            <div class="text-sm text-gray-500 sm:hidden">{{ $user->email }}</div>
                        </td>
                        <td class="hidden px-4 py-3 text-sm text-gray-500 sm:table-cell">{{ $user->email }}</td>
                        <td class="px-4 py-3">
                            <span @class([
                                'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                                'bg-violet-50 text-violet-700 ring-violet-200' => $user->role === 'superadmin',
                                'bg-primary-50 text-primary-700 ring-primary-200' => $user->role === 'admin',
                                'bg-teal-50 text-teal-700 ring-teal-200' => $user->role === 'manager',
                                'bg-amber-50 text-amber-700 ring-amber-200' => $user->role === 'staff',
                                'bg-gray-100 text-gray-600 ring-gray-200' => $user->role === 'user',
                            ])>
                                {{ App\Models\User::roleLabel($user->role) }}
                            </span>
                            @if ($user->isSuspended())
                                <span class="ml-1 inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200" title="Suspended {{ $user->suspended_at->diffForHumans() }}">
                                    Suspended
                                </span>
                            @endif
                            @if ($user->id === auth()->id())
                                <span class="ml-1 text-xs text-gray-400">(you)</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-3">
                                @can('update', $user)
                                    <button type="button" wire:click="openEdit({{ $user->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Edit</button>
                                @endcan
                                @can('suspend', $user)
                                    <button
                                        type="button"
                                        wire:click="toggleSuspend({{ $user->id }})"
                                        class="text-sm font-medium {{ $user->isSuspended() ? 'text-green-700 hover:text-green-900' : 'text-amber-700 hover:text-amber-900' }}"
                                    >
                                        {{ $user->isSuspended() ? 'Reactivate' : 'Suspend' }}
                                    </button>
                                @endcan
                                @can('delete', $user)
                                    <button
                                        type="button"
                                        @click="$dispatch('confirm-modal', {
                                            title: 'Delete user?',
                                            message: @js("Delete {$user->name}? Their folders and files will be moved to your account. This can't be undone."),
                                            confirmLabel: 'Delete',
                                            action: 'delete',
                                            params: [{{ $user->id }}],
                                        })"
                                        class="text-sm font-medium text-red-600 hover:text-red-800"
                                    >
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
    </div>

    {{-- Create/Edit Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="$set('showFormModal', false)">
            <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ $editingId ? 'Edit user' : 'New user' }}</h2>

                <form wire:submit="save" class="mt-4 space-y-4">
                    <div>
                        <x-input-label for="name" value="Name" />
                        <x-text-input wire:model="name" id="name" class="mt-1 block w-full" autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="email" value="Email" />
                        <x-text-input wire:model="email" id="email" type="email" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="password" :value="$editingId ? 'New password (leave blank to keep current)' : 'Password'" />
                        <x-text-input wire:model="password" id="password" type="password" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="role" value="Role" />
                        <select wire:model="role" id="role" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                            @foreach ($this->assignableRoles as $roleOption)
                                <option value="{{ $roleOption }}">{{ App\Models\User::roleLabel($roleOption) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('role')" class="mt-2" />
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" wire:click="$set('showFormModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>{{ $editingId ? 'Save' : 'Create' }}</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <x-confirm-modal />
</div>
