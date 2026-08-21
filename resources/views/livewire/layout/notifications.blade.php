<div class="relative" x-data="{ open: false }" @click.outside="open = false">
    <button
        @click="open = ! open"
        type="button"
        class="relative rounded-md p-1.5"
        @if ($dark)
            :class="darkMode ? 'text-zinc-400 hover:bg-white/5 hover:text-white' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900'"
        @else
            :class="'text-gray-400 hover:bg-gray-100 hover:text-gray-600'"
        @endif
    >
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" /></svg>
        @if ($this->unreadCount > 0)
            <span class="absolute -right-0.5 -top-0.5 flex size-4 items-center justify-center rounded-full bg-red-500 text-[10px] font-semibold text-white">
                {{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="open"
        x-transition
        x-cloak
        class="absolute left-0 top-full z-50 mt-2 w-80 overflow-hidden rounded-md bg-white shadow-lg ring-1 ring-black/5"
    >
        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2.5">
            <p class="text-sm font-medium text-gray-900">Notifications</p>
            @if ($this->unreadCount > 0)
                <button type="button" wire:click="markAllAsRead" class="text-xs font-medium text-primary-700 hover:text-primary-900">Mark all read</button>
            @endif
        </div>

        <div class="max-h-96 overflow-y-auto">
            @forelse ($this->recent as $notification)
                <a
                    href="{{ $notification->data['url'] ?? '#' }}"
                    wire:navigate
                    wire:click="markAsRead('{{ $notification->id }}')"
                    class="block border-b border-gray-50 px-4 py-3 text-sm hover:bg-gray-50 {{ $notification->read_at ? 'text-gray-500' : 'bg-primary-50/60 text-gray-900' }}"
                >
                    <p class="flex items-start gap-2">
                        @if (! $notification->read_at)
                            <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary-600"></span>
                        @endif
                        <span>{{ $notification->data['message'] ?? 'Notification' }}</span>
                    </p>
                    <p class="mt-1 {{ $notification->read_at ? 'pl-0' : 'pl-3.5' }} text-xs text-gray-400">{{ $notification->created_at->diffForHumans() }}</p>
                </a>
            @empty
                <p class="px-4 py-6 text-center text-sm text-gray-500">You're all caught up.</p>
            @endforelse
        </div>
    </div>
</div>
