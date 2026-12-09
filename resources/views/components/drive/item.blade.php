@props(['item', 'showCheckbox' => true, 'showDots' => true])
{{-- The clickable, draggable part of a file or folder in Drive. Its behavior is on the Drive page, shared by every item. --}}
@php $key = $item['key']; @endphp

<div
    class="relative"
    draggable="true"
    @dragstart="dragItem($event, '{{ $key }}')"
    @if ($item['type'] === 'folder')
        @dragover.prevent="dropTarget = '{{ $key }}'"
        @dragleave="dropTarget = null"
        @drop.prevent="dropOnFolder($event, '{{ $key }}')"
    @endif
>
    @if ($showCheckbox)
        <button
            type="button"
            @click.stop="toggleSelected('{{ $key }}')"
            aria-label="Select"
            class="absolute left-2 top-2 z-10 flex size-5 items-center justify-center rounded border"
            :class="isSelected('{{ $key }}') ? 'border-primary-600 bg-primary-600 opacity-100' : 'border-gray-300 bg-white opacity-0 group-hover:opacity-100'"
        >
            <svg x-show="isSelected('{{ $key }}')" x-cloak class="size-3.5 text-white" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
        </button>
    @endif

    @if ($item['pinned_at'] !== null)
        <svg class="pointer-events-none absolute right-2 top-2 z-10 size-3.5 text-gray-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 2a.75.75 0 01.75.75v1.5a5.5 5.5 0 014.75 5.45v1.906l1.28 2.559a.75.75 0 01-.671 1.085H4.89a.75.75 0 01-.671-1.085L5.5 11.606V9.7A5.5 5.5 0 0110.25 4.25v-1.5A.75.75 0 0110 2zM8.05 16a1.95 1.95 0 003.9 0h-3.9z" clip-rule="evenodd" /></svg>
    @endif

    <div
        data-item-body
        @click="clickItem($event, '{{ $key }}')"
        @if ($item['type'] === 'folder') :class="dropTarget === '{{ $key }}' && 'ring-2 ring-primary-500 ring-inset rounded-md bg-primary-50'" @endif
        {{ $attributes->merge(['class' => 'flex w-full cursor-pointer items-center gap-3 text-left']) }}
    >
        {{ $slot }}

        @if ($item['is_favorite'])
            <svg class="size-4 shrink-0 text-amber-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354l-4.627 2.826c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd" /></svg>
        @endif

        @if ($showDots)
            <x-drive.menu-button :key="$key" />
        @endif
    </div>
</div>
