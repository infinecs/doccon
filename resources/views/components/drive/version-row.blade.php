@props(['document', 'version'])

@php
    $uploadedAt = $version->uploaded_at ?? $version->created_at;
    $needsApproval = ! auth()->user()->isSuperAdmin();
    $verb = $version->isApproved() ? 'Restore' : 'Resubmit';
@endphp

<li {{ $attributes->merge(['class' => 'flex items-center justify-between gap-3 rounded-md px-3 py-2 hover:bg-gray-50']) }}>
    <div class="min-w-0">
        <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-900">
            Version {{ $version->version_label }}
            <span @class([
                'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                'bg-amber-50 text-amber-700 ring-amber-200' => $version->isPending(),
                'bg-red-50 text-red-700 ring-red-200' => $version->isRejected(),
                'bg-gray-100 text-gray-600 ring-gray-200' => ! $version->isPending() && ! $version->isRejected(),
            ])>{{ $version->statusLabel() }}</span>
        </p>
        <p class="text-xs text-gray-500" title="{{ $uploadedAt->format('M j, Y g:i A') }}">
            {{ number_format($version->size / 1024, 1) }} KB &middot; {{ $version->uploadedBy?->name ?? 'Unknown' }} &middot; {{ $uploadedAt->diffForHumans() }}
        </p>
        <x-drive.change-notes :type="$version->change_type" :notes="$version->change_notes" class="mt-1" />
        @if ($version->reviewer)
            <p class="text-xs text-gray-500">{{ $version->isRejected() ? 'Rejected' : 'Approved' }} by {{ $version->reviewer->name }}</p>
        @endif
        @if ($version->isRejected() && $version->rejection_reason)
            <p class="text-xs text-red-600">Reason: {{ $version->rejection_reason }}</p>
        @endif
    </div>
    <div class="flex shrink-0 items-center gap-3">
        @can('download', $document)
            <a href="{{ route('documents.versions.download', [$document, $version]) }}" class="text-sm font-medium text-primary-700 hover:text-primary-900">Download</a>
        @endcan
        @if (! $version->isPending() && $version->isPdf() && auth()->user()->can('addVersion', $document))
            <button
                type="button"
                @click="$dispatch('confirm-modal', {
                    title: '{{ $verb }} this version?',
                    message: 'Version {{ $version->version_label }} will be added again as version {{ $document->nextVersionLabel($version->changeTypeWhenAddedAgain()) }}{{ $needsApproval ? ' and sent for approval' : ' and become the current version' }}. Nothing is removed from the history.',
                    confirmLabel: '{{ $verb }}',
                    action: 'restoreVersion',
                    params: [{{ $document->id }}, {{ $version->id }}],
                })"
                class="text-sm font-medium text-gray-600 hover:text-gray-800"
            >
                {{ $verb }}
            </button>
        @endif
    </div>
</li>
