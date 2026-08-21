@php
    $colorClasses = [
        'green' => 'bg-green-50 text-green-700 ring-green-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'amber' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'primary' => 'bg-primary-50 text-primary-700 ring-primary-200',
    ];

    $typeLabels = [
        'file' => 'File activity',
        'permission' => 'Access changes',
        'approval' => 'Approvals',
        'login' => 'Logins',
    ];
@endphp

<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Audit log</h1>
                <p class="mt-1 text-sm text-gray-500">A unified history of file activity, access changes, approvals, and logins.</p>
            </div>
            @if ($this->entries->isNotEmpty())
                <button type="button" wire:click="exportCsv" class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-white px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                    <svg class="size-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v8.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 011.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3ZM4 15a.75.75 0 01.75.75v1.5c0 .414.336.75.75.75h9a.75.75 0 00.75-.75v-1.5a.75.75 0 011.5 0v1.5A2.25 2.25 0 0114.5 19.5h-9A2.25 2.25 0 013.25 17.25v-1.5A.75.75 0 014 15Z" clip-rule="evenodd" /></svg>
                    Export CSV
                </button>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <select wire:model.live="type" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All event types</option>
                @foreach ($typeLabels as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <select wire:model.live="actorId" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                <option value="">All users</option>
                @foreach ($this->actors as $actor)
                    <option value="{{ $actor->id }}">{{ $actor->name }}</option>
                @endforeach
            </select>
            <x-text-input wire:model.live.debounce.300ms="search" type="search" placeholder="Search&hellip;" class="w-56 text-sm" />
            @if ($type !== '' || $actorId !== '' || trim($search) !== '')
                <button type="button" wire:click="$set('type', ''); $set('actorId', ''); $set('search', '')" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                    Clear filters
                </button>
            @endif
        </div>

        <div class="mt-4 overflow-hidden rounded-lg bg-white ring-1 ring-gray-200">
            @if ($this->entries->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                    <svg class="size-12 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <p class="mt-3 text-sm font-medium text-gray-900">No matching activity</p>
                    <p class="text-sm text-gray-500">Try clearing your filters.</p>
                </div>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($this->entries as $entry)
                        <li class="flex items-start gap-3 px-5 py-3">
                            <span @class([
                                'mt-0.5 inline-flex shrink-0 items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                                $colorClasses[$entry['color']] ?? 'bg-gray-100 text-gray-600 ring-gray-200',
                            ])>
                                {{ $entry['badge'] }}
                            </span>
                            <div class="min-w-0 flex-1 text-sm text-gray-700">
                                {{ $entry['summary'] }}
                                <span class="text-gray-400">&middot; {{ $typeLabels[$entry['type']] ?? ucfirst($entry['type']) }}</span>
                            </div>
                            <span class="shrink-0 text-xs text-gray-400" title="{{ $entry['created_at']->format('M j, Y g:i A') }}">{{ $entry['created_at']->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
