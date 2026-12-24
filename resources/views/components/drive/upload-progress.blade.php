{{-- The bar shown while files are being sent. Reads uploading and uploadProgress from the Alpine data around it. --}}
<div x-show="uploading" x-cloak role="status" {{ $attributes }}>
    <div class="flex items-center justify-between gap-3 text-sm text-gray-600">
        <span class="flex items-center gap-2">
            <svg class="h-4 w-4 animate-spin text-primary-700" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.4 0 0 5.4 0 12h4z" />
            </svg>
            <span x-text="uploadProgress < 100 ? 'Loading file, please wait' : 'Almost done'"></span>
        </span>
        <span class="tabular-nums" x-text="uploadProgress + '%'"></span>
    </div>
    <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200">
        <div class="h-full rounded-full bg-primary-700 transition-all duration-200" x-bind:style="{ width: uploadProgress + '%' }"></div>
    </div>
</div>
