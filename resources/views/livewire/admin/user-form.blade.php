<div class="py-8">
    <div class="mx-auto max-w-xl px-4">
        <a href="{{ route('admin.users', $listFilters) }}" wire:navigate class="text-sm font-medium text-primary-700 hover:text-primary-900">&larr; Users</a>
        <h1 class="mt-2 text-xl font-semibold text-gray-900">{{ $editingId ? 'Edit user' : 'New user' }}</h1>

        <div class="mt-5 rounded-lg bg-white p-6 ring-1 ring-gray-200">
            <form wire:submit="save" class="space-y-4">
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
                    <p class="text-xs text-gray-500">They'll be asked to choose their own password the first time they sign in, then offered Google Authenticator.</p>
                @endunless

                <div class="flex justify-end gap-3 pt-2">
                    <a href="{{ route('admin.users', $listFilters) }}" wire:navigate class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</a>
                    <x-primary-button wire:loading.attr="disabled" wire:target="save">{{ $editingId ? 'Save' : 'Create' }}</x-primary-button>
                </div>
            </form>
        </div>
    </div>
</div>
