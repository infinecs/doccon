@props(['type' => null, 'notes' => null])

@if ($type || $notes)
    <div {{ $attributes->merge(['class' => 'text-xs text-gray-600']) }}>
        @if ($type)
            <p class="font-medium">{{ \App\Models\DocumentVersion::changeTypeLabel($type) }}</p>
        @endif
        @if ($notes)
            <p class="whitespace-pre-line break-words">{{ $notes }}</p>
        @endif
    </div>
@endif
