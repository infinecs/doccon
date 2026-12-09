<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $avatar = null;

    public function updateAvatar(): void
    {
        $this->validate([
            'avatar' => ['required', 'image', 'max:2048'],
        ]);

        $user = Auth::user();
        $oldAvatar = $user->avatar;

        $path = $this->avatar->store('avatars', 'public');
        $user->update(['avatar' => $path]);

        if ($oldAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }

        $this->reset('avatar');
        $this->dispatch('avatar-updated');
    }

    public function removeAvatar(): void
    {
        $user = Auth::user();

        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
            $user->update(['avatar' => null]);
        }

        $this->dispatch('avatar-updated');
    }
}; ?>

<section>
    <header>
        <h2 class="text-base font-semibold text-gray-900">{{ __('Profile photo') }}</h2>
        <p class="mt-1 text-sm text-gray-500">{{ __('Shown across the app next to your name.') }}</p>
    </header>

    <div class="mt-6 flex items-center gap-5" x-data="{ preview: null }">
        @if ($avatar)
            <img src="{{ $avatar->temporaryUrl() }}" class="size-16 shrink-0 rounded-full object-cover ring-1 ring-gray-200">
        @elseif (auth()->user()->avatar)
            <img src="{{ auth()->user()->avatarUrl() }}" class="size-16 shrink-0 rounded-full object-cover ring-1 ring-gray-200">
        @else
            <div class="flex size-16 shrink-0 items-center justify-center rounded-full bg-primary-700 text-lg font-semibold text-white">
                {{ auth()->user()->initials() }}
            </div>
        @endif

        <div>
            <div class="flex items-center gap-3">
                <label class="inline-flex cursor-pointer items-center rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <span>{{ __('Upload photo') }}</span>
                    <input type="file" wire:model="avatar" accept="image/*" class="hidden">
                </label>

                @if (auth()->user()->avatar)
                    <button type="button" wire:click="removeAvatar" wire:confirm="Remove your profile photo?" class="text-sm font-medium text-red-600 hover:text-red-800">
                        {{ __('Remove') }}
                    </button>
                @endif
            </div>
            <p class="mt-2 text-xs text-gray-500">JPG, PNG or GIF. Max 2MB.</p>
            <x-input-error class="mt-2" :messages="$errors->get('avatar')" />
            <div wire:loading wire:target="avatar" class="mt-2 text-xs text-gray-500">{{ __('Uploading…') }}</div>
        </div>
    </div>

    @if ($avatar)
        <div class="mt-4 flex items-center gap-3">
            <x-primary-button wire:click="updateAvatar" wire:loading.attr="disabled" wire:target="updateAvatar">{{ __('Save photo') }}</x-primary-button>
            <button type="button" wire:click="$set('avatar', null)" class="text-sm font-medium text-gray-600 hover:text-gray-800">{{ __('Cancel') }}</button>
            <x-action-message class="me-3" on="avatar-updated">{{ __('Saved.') }}</x-action-message>
        </div>
    @else
        <x-action-message class="mt-4" on="avatar-updated">{{ __('Saved.') }}</x-action-message>
    @endif
</section>
