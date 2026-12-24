@props(['document', 'toRead' => false])

@if ($document->isApproved())
    <span class="inline-flex items-center rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">Approved</span>
@elseif ($document->isRejected())
    <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">Rejected</span>
@else
    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">Pending approval</span>
@endif

<x-drive.review-status :document="$document" />

@if ($toRead)
    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">Please read</span>
@endif

{{-- A newer version that isn't in use. Everyone else just sees the approved one. --}}
@if (($newer = $document->newerVersion()) && auth()->user()->can('viewUnapproved', $document))
    @if ($newer->isPending())
        <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">v{{ $newer->version_label }} pending</span>
    @elseif ($newer->isRejected())
        <span class="inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">v{{ $newer->version_label }} rejected</span>
    @endif
@endif
