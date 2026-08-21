@php
    $formatBytes = function (int $bytes): string {
        if ($bytes <= 0) {
            return '0 KB';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 1).' '.$units[$power];
    };

    $activityColors = [
        'uploaded' => 'bg-green-50 text-green-700 ring-green-200',
        'deleted' => 'bg-red-50 text-red-700 ring-red-200',
        'restored' => 'bg-primary-50 text-primary-700 ring-primary-200',
        'version_restored' => 'bg-primary-50 text-primary-700 ring-primary-200',
        'resubmitted' => 'bg-primary-50 text-primary-700 ring-primary-200',
        'versioned' => 'bg-amber-50 text-amber-700 ring-amber-200',
    ];
@endphp

<div class="py-8">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <h1 class="text-xl font-semibold text-gray-900">Dashboard</h1>
        <p class="mt-1 text-sm text-gray-500">
            {{ auth()->user()->isAdmin() ? 'An overview of everything in the drive.' : 'An overview of your files and activity.' }}
        </p>

        {{-- Stat tiles --}}
        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            <a href="{{ route('drive.index') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Storage used</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $formatBytes($this->stats['storage_bytes']) }}</p>
            </a>
            <a href="{{ route('drive.index') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ auth()->user()->isAdmin() ? 'Documents' : 'Your documents' }}</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $this->stats['document_count'] }}</p>
            </a>
            <a href="{{ route('drive.index') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ auth()->user()->isAdmin() ? 'Folders' : 'Your folders' }}</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $this->stats['folder_count'] }}</p>
            </a>
            <a href="{{ route('drive.trash') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">In trash</p>
                <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $this->stats['trashed_count'] }}</p>
            </a>
            <a href="{{ route('drive.index') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Your pending uploads</p>
                <p class="mt-1 text-2xl font-semibold {{ $this->stats['my_pending'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">{{ $this->stats['my_pending'] }}</p>
            </a>
            @if (auth()->user()->canApprove())
                <a href="{{ route('drive.approvals') }}" wire:navigate class="rounded-lg bg-white p-4 ring-1 ring-gray-200 hover:ring-primary-300">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Awaiting your review</p>
                    <p class="mt-1 text-2xl font-semibold {{ $this->stats['awaiting_review'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">{{ $this->stats['awaiting_review'] }}</p>
                </a>
            @endif
        </div>

        {{-- Recently viewed --}}
        @if ($this->recentlyViewed->isNotEmpty())
            <div class="mt-6 rounded-lg bg-white ring-1 ring-gray-200">
                <div class="border-b border-gray-100 px-5 py-3">
                    <h2 class="text-sm font-medium text-gray-900">Recently viewed</h2>
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach ($this->recentlyViewed as $access)
                        <li>
                            <a href="{{ route('drive.index', ['folder' => $access->document->folder_id]) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50">
                                <svg class="size-5 shrink-0 text-gray-400" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="truncate font-medium text-gray-900">{{ $access->document->original_name }}</p>
                                    <p class="truncate text-xs text-gray-400">{{ $access->document->folder?->name ?? 'Drive root' }}</p>
                                </div>
                                <span class="shrink-0 text-xs text-gray-400">{{ $access->created_at->diffForHumans() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Recent activity --}}
        <div class="mt-6 rounded-lg bg-white ring-1 ring-gray-200">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-medium text-gray-900">Recent activity</h2>
            </div>

            @if ($this->recentActivity->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-12 text-center">
                    <svg class="size-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <p class="mt-3 text-sm text-gray-500">No activity yet.</p>
                </div>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($this->recentActivity as $activity)
                        <li class="flex items-start gap-3 px-5 py-3">
                            <span @class([
                                'mt-0.5 inline-flex shrink-0 items-center rounded-full px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                                $activityColors[$activity->action] ?? 'bg-gray-100 text-gray-600 ring-gray-200',
                            ])>
                                {{ $activity->label() }}
                            </span>
                            <div class="min-w-0 flex-1 text-sm text-gray-700">
                                <span class="font-medium text-gray-900">{{ $activity->document_name }}</span>
                                by {{ $activity->user->name ?? 'a deleted user' }}
                                <span class="text-gray-400">in {{ $activity->folder?->name ?? 'Drive root' }}</span>
                            </div>
                            <span class="shrink-0 text-xs text-gray-400" title="{{ $activity->created_at->format('M j, Y g:i A') }}">{{ $activity->created_at->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
