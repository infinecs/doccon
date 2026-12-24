{{-- The windows for Concerns\ManagesDocumentControl. --}}

@if ($this->detailsDocument)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeDocumentDetails" @keydown.escape.window="$wire.closeDocumentDetails()">
        <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Code and title</h2>
            <p class="mt-1 truncate text-sm text-gray-500" title="{{ $this->detailsDocument->original_name }}">{{ $this->detailsDocument->original_name }}</p>

            <form wire:submit="saveDocumentDetails" class="mt-4 space-y-4">
                <div>
                    <x-input-label for="detailsCode" value="Document code" />
                    <x-text-input wire:model="detailsCode" id="detailsCode" class="mt-1 block w-full" maxlength="50" autocomplete="off" autofocus />
                    <x-input-error :messages="$errors->get('detailsCode')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="detailsTitle" value="Title" />
                    <x-text-input wire:model="detailsTitle" id="detailsTitle" class="mt-1 block w-full" maxlength="255" autocomplete="off" :placeholder="pathinfo($this->detailsDocument->original_name, PATHINFO_FILENAME)" />
                    <p class="mt-1 text-xs text-gray-500">Leave it empty to use the file name.</p>
                    <x-input-error :messages="$errors->get('detailsTitle')" class="mt-2" />
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeDocumentDetails" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                    <x-primary-button>Save</x-primary-button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($this->completingReview)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeCompleteReview" @keydown.escape.window="$wire.closeCompleteReview()">
        <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Mark as reviewed?</h2>
            <p class="mt-2 text-sm text-gray-600">
                You confirm that &ldquo;{{ $this->completingReview->displayTitle() }}&rdquo; version {{ $this->completingReview->version_label }} is still correct and needs no change.
                @if ($months = $this->completingReview->folder?->reviewMonths())
                    Its next review will be due on {{ today()->addMonthsNoOverflow($months)->format('M j, Y') }}.
                @endif
            </p>
            <p class="mt-2 text-sm text-gray-600">If something has to change, cancel this and upload a new version instead.</p>
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" wire:click="closeCompleteReview" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                <x-primary-button type="button" wire:click="completeReview" wire:loading.attr="disabled" wire:target="completeReview">Mark as reviewed</x-primary-button>
            </div>
        </div>
    </div>
@endif

@if ($this->retiring)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" wire:click.self="closeMakeObsolete" @keydown.escape.window="$wire.closeMakeObsolete()">
        <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
            <h2 class="text-lg font-medium text-gray-900">Make obsolete</h2>
            <p class="mt-1 truncate text-sm font-medium text-gray-700" title="{{ $this->retiring->original_name }}">{{ $this->retiring->original_name }}</p>
            <p class="mt-1 text-sm text-gray-500">It disappears from Drive and its share links stop working. It stays on record in the Document list under &ldquo;Obsolete&rdquo;, where it can be put back in use.</p>

            <form wire:submit="makeObsolete" class="mt-4 space-y-4">
                <div>
                    <x-input-label for="obsoleteReason" value="Reason" />
                    <textarea wire:model="obsoleteReason" id="obsoleteReason" rows="3" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500"></textarea>
                    <x-input-error :messages="$errors->get('obsoleteReason')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="replacedById" value="Replaced by (optional)" />
                    <select wire:model="replacedById" id="replacedById" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">Nothing replaces it</option>
                        @foreach ($this->replacementOptions as $option)
                            <option value="{{ $option->id }}">{{ trim($option->code.' '.$option->displayTitle()) }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('replacedById')" class="mt-2" />
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" wire:click="closeMakeObsolete" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">Cancel</button>
                    <x-danger-button type="submit" wire:loading.attr="disabled" wire:target="makeObsolete">Make obsolete</x-danger-button>
                </div>
            </form>
        </div>
    </div>
@endif
