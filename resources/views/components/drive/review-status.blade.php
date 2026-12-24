@props(['document'])

{{-- Only says something when a review is overdue or close. --}}
@if ($document->isReviewOverdue())
    <span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200']) }} title="Was due on {{ $document->reviewDueAt()->format('M j, Y') }}">
        <svg class="size-3 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6Zm0 8a1 1 0 100-2 1 1 0 000 2Z" clip-rule="evenodd" /></svg>
        Review overdue
    </span>
@elseif ($document->isReviewDueSoon())
    <span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200']) }}>Review due {{ $document->reviewDueAt()->format('M j') }}</span>
@endif
