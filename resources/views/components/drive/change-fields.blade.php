@props(['typeModel', 'notesModel', 'minorLabel' => null, 'majorLabel' => null])

<fieldset>
    <legend class="text-sm font-medium text-gray-700">What kind of change is this?</legend>
    <div class="mt-2 space-y-2">
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="radio" wire:model="{{ $typeModel }}" name="{{ $typeModel }}" value="minor" class="size-4 border-gray-300 text-primary-600 focus:ring-primary-500">
            <span>Minor change{{ $minorLabel ? " (becomes V{$minorLabel})" : '' }}</span>
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="radio" wire:model="{{ $typeModel }}" name="{{ $typeModel }}" value="major" class="size-4 border-gray-300 text-primary-600 focus:ring-primary-500">
            <span>Major change{{ $majorLabel ? " (becomes V{$majorLabel})" : '' }}</span>
        </label>
    </div>
    <x-input-error :messages="$errors->get($typeModel)" class="mt-2" />
</fieldset>

<div class="mt-4">
    <x-input-label :for="$notesModel" value="What changed? (optional)" />
    <textarea wire:model="{{ $notesModel }}" id="{{ $notesModel }}" rows="3" maxlength="2000" placeholder="e.g. Updated the contact details in section 3" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"></textarea>
    <x-input-error :messages="$errors->get($notesModel)" class="mt-2" />
</div>
