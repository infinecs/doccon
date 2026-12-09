@php
    $roleClasses = [
        'superadmin' => 'bg-violet-50 text-violet-700 ring-violet-200',
        'admin' => 'bg-primary-50 text-primary-700 ring-primary-200',
        'manager' => 'bg-teal-50 text-teal-700 ring-teal-200',
        'staff' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'user' => 'bg-gray-100 text-gray-600 ring-gray-200',
    ];
    $chip = 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset';
    $secondaryButton = 'inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50';
@endphp

<div class="py-8">
    <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4 px-4 sm:px-0">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Users</h1>
                <p class="mt-1 text-sm text-gray-500">{{ $this->totalUsers }} {{ \Illuminate\Support\Str::plural('account', $this->totalUsers) }}. Manage roles, sign-in security and access.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="exportCsv" class="{{ $secondaryButton }}">
                    <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M10.75 2.75a.75.75 0 00-1.5 0v8.614L6.295 8.235a.75.75 0 10-1.09 1.03l4.25 4.5a.75.75 0 001.09 0l4.25-4.5a.75.75 0 00-1.09-1.03l-2.955 3.129V2.75z" /><path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" /></svg>
                    Export
                </button>
                @can('create', App\Models\User::class)
                    <button type="button" wire:click="openImport" class="{{ $secondaryButton }}">
                        <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path d="M9.25 13.25a.75.75 0 001.5 0V4.636l2.955 3.129a.75.75 0 001.09-1.03l-4.25-4.5a.75.75 0 00-1.09 0l-4.25 4.5a.75.75 0 101.09 1.03L9.25 4.636v8.614z" /><path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" /></svg>
                        Import
                    </button>
                    <button type="button" wire:click="openCreate" class="inline-flex items-center gap-1.5 rounded-md bg-primary-700 px-3 py-2 text-sm font-medium text-white hover:bg-primary-600">
                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v5h5a1 1 0 1 1 0 2h-5v5a1 1 0 1 1-2 0v-5H4a1 1 0 1 1 0-2h5V4a1 1 0 0 1 1-1Z" /></svg>
                        New User
                    </button>
                @endcan
            </div>
        </div>

        {{-- Search and filters; the selection bar covers them while users are selected --}}
        <div class="relative mt-5 px-4 sm:px-0">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative flex-1 sm:max-w-sm">
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" /></svg>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Search name, email, department…"
                    aria-label="Search users"
                    class="block w-full rounded-md border-gray-300 pl-9 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"
                >
            </div>
            <select wire:model.live="roleFilter" aria-label="Filter by role" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All roles</option>
                @foreach (array_reverse(App\Models\User::ROLES) as $roleOption)
                    <option value="{{ $roleOption }}">{{ App\Models\User::roleLabel($roleOption) }}</option>
                @endforeach
            </select>
            <select wire:model.live="statusFilter" aria-label="Filter by status" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">Any status</option>
                @foreach (App\Livewire\Admin\Users::STATUSES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @if ($this->isFiltered())
                <button type="button" wire:click="clearFilters" class="text-sm font-medium text-gray-600 hover:text-gray-900">Clear filters</button>
                <span class="text-sm text-gray-500 sm:ml-auto">{{ $this->users->count() }} of {{ $this->totalUsers }} shown</span>
            @endif
        </div>
        @if (count($selected) > 0)
        <div class="absolute inset-y-0 left-4 right-4 flex items-center justify-between rounded-md bg-primary-50 px-4 ring-1 ring-primary-200 sm:left-0 sm:right-0">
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
        </div>


        <div class="mt-4 overflow-hidden bg-white ring-1 ring-gray-200 sm:rounded-lg">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="w-10 px-4 py-2.5">
                            <input
                                type="checkbox"
                                wire:click="toggleSelectAll"
                                @checked(count($selected) > 0 && count($selected) >= count($this->selectableIds))
                                aria-label="Select all"
                                class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                            >
                        </th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">User</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 md:table-cell">Department</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Role</th>
                        <th class="hidden px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 lg:table-cell">Last login</th>
                        <th class="px-4 py-2.5"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->users as $user)
                        <tr wire:key="user-{{ $user->id }}" @class(['hover:bg-gray-50', 'bg-gray-50/60' => $user->isSuspended()])>
                            <td class="px-4 py-3">
                                @can('suspend', $user)
                                    <input type="checkbox" wire:model.live="selected" value="{{ $user->id }}" aria-label="Select {{ $user->name }}" class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                @endcan
                            </td>
                            <td class="w-2/5 max-w-0 px-4 py-3">
                                <button type="button" wire:click="viewUser({{ $user->id }})" class="group flex w-full min-w-0 items-center gap-3 text-left">
                                    @if ($user->avatar)
                                        <img src="{{ $user->avatarUrl() }}" alt="" class="size-9 shrink-0 rounded-full object-cover">
                                    @else
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-800">{{ $user->initials() }}</span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium text-gray-900 group-hover:text-primary-700 group-hover:underline">
                                            {{ $user->name }}
                                            @if ($user->id === auth()->id())
                                                <span class="text-xs font-normal text-gray-400">(you)</span>
                                            @endif
                                        </span>
                                        <span class="block truncate text-sm text-gray-500">{{ $user->email }}</span>
                                    </span>
                                </button>
                            </td>
                            <td class="hidden max-w-48 px-4 py-3 md:table-cell">
                                <div class="truncate text-sm text-gray-700">{{ $user->department ?: '—' }}</div>
                                @if ($user->job_title)
                                    <div class="truncate text-xs text-gray-500">{{ $user->job_title }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="{{ $chip }} {{ $roleClasses[$user->role] ?? $roleClasses['user'] }}">{{ App\Models\User::roleLabel($user->role) }}</span>
                                    @if ($user->isSuspended())
                                        <span class="{{ $chip }} bg-red-50 text-red-700 ring-red-200" title="Suspended {{ $user->suspended_at->diffForHumans() }}">Suspended</span>
                                    @endif
                                    @if ($user->must_change_password)
                                        <span class="{{ $chip }} bg-gray-50 text-gray-600 ring-gray-200" title="Must choose a new password at next sign-in">Password change</span>
                                    @endif
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-sm text-gray-500 lg:table-cell">
                                @if ($user->last_login_at)
                                    <span title="{{ $user->last_login_at->format('M j, Y g:i A') }}">{{ $user->last_login_at->diffForHumans() }}</span>
                                @else
                                    <span class="text-gray-400">Never</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    @can('update', $user)
                                        <button type="button" wire:click="openEdit({{ $user->id }})" class="text-sm font-medium text-primary-700 hover:text-primary-900">Edit</button>
                                    @endcan
                                    <button type="button" wire:click="viewUser({{ $user->id }})" class="text-sm font-medium text-gray-600 hover:text-gray-900">Details</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-sm text-gray-500">
                                No users match these filters.
                                <button type="button" wire:click="clearFilters" class="font-medium text-primary-700 hover:text-primary-900">Clear filters</button>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- User details panel --}}
    @if ($viewing = $this->viewingUser)
        @php $details = $this->viewingDetails; $canManage = auth()->user()->can('update', $viewing); @endphp
        <div class="fixed inset-0 z-40 bg-gray-900/40" wire:click="closeUser"></div>
        <aside class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md flex-col bg-white shadow-xl" role="dialog" aria-modal="true" aria-label="User details" @keydown.escape.window="$wire.closeUser()">
            <div class="flex items-start gap-4 border-b border-gray-100 p-6">
                @if ($viewing->avatar)
                    <img src="{{ $viewing->avatarUrl() }}" alt="" class="size-14 shrink-0 rounded-full object-cover">
                @else
                    <span class="flex size-14 shrink-0 items-center justify-center rounded-full bg-primary-700 text-lg font-semibold text-white">{{ $viewing->initials() }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-lg font-semibold text-gray-900">{{ $viewing->name }}</h2>
                    <p class="truncate text-sm text-gray-500">{{ $viewing->email }}</p>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <span class="{{ $chip }} {{ $roleClasses[$viewing->role] ?? $roleClasses['user'] }}">{{ App\Models\User::roleLabel($viewing->role) }}</span>
                        @if ($viewing->isSuspended())
                            <span class="{{ $chip }} bg-red-50 text-red-700 ring-red-200">Suspended</span>
                        @else
                            <span class="{{ $chip }} bg-green-50 text-green-700 ring-green-200">Active</span>
                        @endif
                        @if ($viewing->must_change_password)
                            <span class="{{ $chip }} bg-gray-50 text-gray-600 ring-gray-200">Password change required</span>
                        @endif
                    </div>
                </div>
                <button type="button" wire:click="closeUser" class="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600" aria-label="Close">
                    <svg class="size-5" viewBox="0 0 20 20" fill="currentColor"><path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" /></svg>
                </button>
            </div>

            <div class="flex-1 space-y-6 overflow-y-auto p-6">
                @if ($panelMessage)
                    <p class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800 ring-1 ring-inset ring-green-200">{{ $panelMessage }}</p>
                @endif

                @if ($temporaryPassword)
                    <div class="rounded-md bg-amber-50 px-3 py-3 ring-1 ring-inset ring-amber-200" x-data="{ copied: false }">
                        <p class="flex items-center justify-between gap-2 text-sm text-gray-900">
                            <span>Temporary password: <code class="select-all font-semibold">{{ $temporaryPassword }}</code></span>
                            <button type="button" @click="copied = true; try { navigator.clipboard.writeText(@js($temporaryPassword)) } catch (e) {} setTimeout(() => copied = false, 1200)" class="shrink-0 text-xs font-medium text-primary-700 hover:text-primary-900">
                                <span x-show="! copied">Copy</span><span x-show="copied" x-cloak class="text-green-600">Copied!</span>
                            </button>
                        </p>
                        <p class="mt-1 text-xs text-amber-800">Give it to {{ $viewing->name }} privately. It's shown only once, and they'll have to choose their own password when they sign in.</p>
                    </div>
                @endif

                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                    @foreach ([
                        'Job title' => $viewing->job_title ?: '—',
                        'Department' => $viewing->department ?: '—',
                        'Phone' => $viewing->phone ?: '—',
                        'Member since' => $viewing->created_at->format('M j, Y'),
                        'Last login' => $viewing->last_login_at?->diffForHumans() ?? 'Never',
                        'Two-factor login' => $viewing->hasEnabledTwoFactorAuthentication() ? 'On' : 'Off',
                        'Owns' => $details['documents'].' '.\Illuminate\Support\Str::plural('file', $details['documents']).', '.$details['folders'].' '.\Illuminate\Support\Str::plural('folder', $details['folders']),
                        'Signed in on' => $details['sessions'] === null ? '—' : $details['sessions'].' '.\Illuminate\Support\Str::plural('device', $details['sessions']),
                    ] as $label => $value)
                        <div class="min-w-0">
                            <dt class="text-xs text-gray-500">{{ $label }}</dt>
                            <dd class="truncate text-gray-900">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="col-span-2">
                        <dt class="text-xs text-gray-500">Teams</dt>
                        <dd class="mt-1 flex flex-wrap gap-1">
                            @forelse ($viewing->teams as $team)
                                <span class="{{ $chip }} bg-gray-50 text-gray-700 ring-gray-200">{{ $team->name }}</span>
                            @empty
                                <span class="text-sm text-gray-900">—</span>
                            @endforelse
                        </dd>
                    </div>
                </dl>

                @if ($canManage)
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Password &amp; sign-in</h3>
                        <div class="mt-2 divide-y divide-gray-100 rounded-lg ring-1 ring-gray-200">
                            <button type="button" wire:click="sendPasswordReset({{ $viewing->id }})" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50">
                                <span><span class="block text-sm font-medium text-gray-900">Email a password reset link</span><span class="block text-xs text-gray-500">They choose a new password from the link.</span></span>
                            </button>
                            <button type="button" wire:click="createTemporaryPassword({{ $viewing->id }})" wire:confirm="Replace {{ $viewing->name }}'s password with a temporary one? Their current password stops working." class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50">
                                <span><span class="block text-sm font-medium text-gray-900">Create a temporary password</span><span class="block text-xs text-gray-500">For when email isn't an option. They must change it when they sign in.</span></span>
                            </button>
                            <button type="button" wire:click="toggleRequirePasswordChange({{ $viewing->id }})" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50">
                                <span><span class="block text-sm font-medium text-gray-900">Require a password change</span><span class="block text-xs text-gray-500">Asked to choose a new password before using the app.</span></span>
                                <span @class(['relative inline-flex h-5 w-9 shrink-0 rounded-full transition', 'bg-primary-600' => $viewing->must_change_password, 'bg-gray-200' => ! $viewing->must_change_password])>
                                    <span @class(['absolute top-0.5 size-4 rounded-full bg-white shadow transition', 'left-4.5' => $viewing->must_change_password, 'left-0.5' => ! $viewing->must_change_password])></span>
                                </span>
                            </button>
                            <button type="button" wire:click="signOutEverywhere({{ $viewing->id }})" wire:confirm="Sign {{ $viewing->name }} out on every device?" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50">
                                <span><span class="block text-sm font-medium text-gray-900">Sign out of all devices</span><span class="block text-xs text-gray-500">Ends every session, including "remember me".</span></span>
                            </button>
                            @if ($viewing->hasEnabledTwoFactorAuthentication())
                                <button type="button" wire:click="resetTwoFactor({{ $viewing->id }})" wire:confirm="Turn off two-factor login for {{ $viewing->name }}? Do this only if they lost their authenticator app." class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50">
                                    <span><span class="block text-sm font-medium text-gray-900">Reset two-factor login</span><span class="block text-xs text-gray-500">For a lost phone. They can set it up again afterwards.</span></span>
                                </button>
                            @endif
                        </div>
                    </section>

                    <section class="flex flex-wrap gap-2">
                        <button type="button" wire:click="openEdit({{ $viewing->id }})" class="{{ $secondaryButton }}">Edit details</button>
                        <button type="button" wire:click="toggleSuspend({{ $viewing->id }})" class="{{ $secondaryButton }} {{ $viewing->isSuspended() ? 'text-green-700' : 'text-amber-700' }}">
                            {{ $viewing->isSuspended() ? 'Reactivate' : 'Suspend' }}
                        </button>
                        <button
                            type="button"
                            @click="$dispatch('confirm-modal', {
                                title: 'Delete user?',
                                message: @js("Delete {$viewing->name}? Their folders and files will be moved to your account. This can't be undone."),
                                confirmLabel: 'Delete',
                                action: 'delete',
                                params: [{{ $viewing->id }}],
                            })"
                            class="{{ $secondaryButton }} text-red-600"
                        >
                            Delete
                        </button>
                    </section>
                @endif

                <section>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Recent file activity</h3>
                    <ul class="mt-2 space-y-2">
                        @forelse ($details['activity'] as $activity)
                            <li class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate text-gray-700"><span class="text-gray-500">{{ $activity->label() }}</span> &middot; {{ $activity->document_name }}</span>
                                <span class="shrink-0 text-xs text-gray-400">{{ $activity->created_at->diffForHumans() }}</span>
                            </li>
                        @empty
                            <li class="text-sm text-gray-500">No file activity yet.</li>
                        @endforelse
                    </ul>
                </section>

                <section>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Recent logins</h3>
                    <ul class="mt-2 space-y-2">
                        @forelse ($details['logins'] as $login)
                            <li class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate text-gray-700" title="{{ $login->user_agent }}">{{ $login->ip_address ?: 'Unknown address' }}</span>
                                <span class="shrink-0 text-xs text-gray-400">{{ $login->created_at->format('M j, Y g:i A') }}</span>
                            </li>
                        @empty
                            <li class="text-sm text-gray-500">No logins recorded.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </aside>
    @endif

    {{-- Create/Edit Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="$set('showFormModal', false)">
            <div class="w-full max-w-lg rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ $editingId ? 'Edit user' : 'New user' }}</h2>

                <form wire:submit="save" class="mt-4 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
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
                            <x-input-label for="jobTitle" value="Job title (optional)" />
                            <x-text-input wire:model="jobTitle" id="jobTitle" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get('jobTitle')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="department" value="Department (optional)" />
                            <x-text-input wire:model="department" id="department" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get('department')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="phone" value="Phone (optional)" />
                            <x-text-input wire:model="phone" id="phone" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="role" value="Role" />
                            <select wire:model="role" id="role" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                @foreach ($this->assignableRoles as $roleOption)
                                    <option value="{{ $roleOption }}">{{ App\Models\User::roleLabel($roleOption) }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('role')" class="mt-2" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="password" :value="$editingId ? 'New password (leave blank to keep current)' : 'Password'" />
                        <x-text-input wire:model="password" id="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>

                    @unless ($editingId)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model="requirePasswordChange" class="size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            Ask them to choose their own password when they first sign in
                        </label>
                    @endunless

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" wire:click="$set('showFormModal', false)" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                        <x-primary-button>{{ $editingId ? 'Save' : 'Create' }}</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Import Modal --}}
    @if ($showImportModal)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeImport">
            <div class="flex max-h-[85vh] w-full max-w-lg flex-col rounded-lg bg-white p-6 shadow-xl">
                <h2 class="text-lg font-medium text-gray-900">Import users</h2>

                @if ($importResult === null)
                    <p class="mt-1 text-sm text-gray-500">
                        Upload a CSV file with a header row. Columns: <code class="text-xs">name</code>, <code class="text-xs">email</code>, and optionally
                        <code class="text-xs">role</code>, <code class="text-xs">department</code>, <code class="text-xs">job_title</code>, <code class="text-xs">phone</code>.
                        Emails that already have an account are skipped.
                    </p>
                    <button type="button" wire:click="downloadTemplate" class="mt-2 self-start text-sm font-medium text-primary-700 hover:text-primary-900">Download a template</button>

                    <form wire:submit="import" class="mt-4 space-y-4">
                        <div>
                            <input type="file" wire:model="importFile" accept=".csv,text/csv" class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                            <div wire:loading wire:target="importFile" class="mt-1 text-xs text-gray-500">Uploading…</div>
                            <x-input-error :messages="$errors->get('importFile')" class="mt-2" />
                        </div>
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model="importSendResetLinks" class="mt-0.5 size-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                            <span>Email each new user a link to set their password<span class="block text-xs text-gray-500">If you turn this off, you'll get a temporary password for each person to pass on.</span></span>
                        </label>
                        <div class="flex justify-end gap-3">
                            <button type="button" wire:click="closeImport" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                            <x-primary-button wire:loading.attr="disabled" wire:target="importFile, import">Import</x-primary-button>
                        </div>
                    </form>
                @else
                    <div class="mt-3 min-h-0 flex-1 space-y-4 overflow-y-auto">
                        <p class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800 ring-1 ring-inset ring-green-200">
                            {{ $importResult['created'] }} {{ \Illuminate\Support\Str::plural('user', $importResult['created']) }} added{{ $importResult['created'] && $importSendResetLinks ? ' and emailed a link to set their password' : '' }}.
                        </p>

                        @if ($importResult['passwords'])
                            <div x-data="{ copied: false }">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-sm font-medium text-gray-900">Temporary passwords</h3>
                                    <button type="button" @click="copied = true; try { navigator.clipboard.writeText(@js(collect($importResult['passwords'])->map(fn ($p) => $p['email']."\t".$p['password'])->join("\n"))) } catch (e) {} setTimeout(() => copied = false, 1200)" class="text-xs font-medium text-primary-700 hover:text-primary-900">
                                        <span x-show="! copied">Copy all</span><span x-show="copied" x-cloak class="text-green-600">Copied!</span>
                                    </button>
                                </div>
                                <p class="text-xs text-gray-500">Shown only once. Each person must choose their own password when they sign in.</p>
                                <ul class="mt-2 divide-y divide-gray-100 rounded-md ring-1 ring-gray-200">
                                    @foreach ($importResult['passwords'] as $entry)
                                        <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                            <span class="min-w-0 truncate text-gray-700">{{ $entry['email'] }}</span>
                                            <code class="select-all font-semibold text-gray-900">{{ $entry['password'] }}</code>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($importResult['skipped'])
                            <div>
                                <h3 class="text-sm font-medium text-gray-900">Skipped ({{ count($importResult['skipped']) }})</h3>
                                <ul class="mt-1 space-y-1 text-sm text-amber-800">
                                    @foreach ($importResult['skipped'] as $reason)
                                        <li>{{ $reason }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    <div class="mt-4 flex justify-end">
                        <x-primary-button type="button" wire:click="closeImport">Done</x-primary-button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <x-confirm-modal />
</div>
