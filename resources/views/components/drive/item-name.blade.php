@props(['item', 'previewable' => false])
{{--
    A file's or folder's name. Where one click opens it, it's underlined on hover; clicking
    anywhere else on the item selects it. A folder is a real link, so it can open in a new tab.
--}}
@php
    $classes = 'min-w-0 truncate text-sm text-gray-900';
    $linkClasses = $classes.' cursor-pointer hover:text-primary-700 hover:underline focus-visible:text-primary-700 focus-visible:underline focus-visible:outline-none';
@endphp

@if ($item['type'] === 'folder')
    <a
        href="{{ route('drive.index', ['folder' => $item['model']->id]) }}"
        draggable="false"
        data-item-link
        @click.stop="if (! $event.ctrlKey && ! $event.metaKey && ! $event.shiftKey) { $event.preventDefault(); openItem('{{ $item['key'] }}') }"
        title="{{ $item['name'] }}"
        {{ $attributes->class($linkClasses) }}
    >{{ $item['name'] }}</a>
@elseif ($previewable)
    <span
        role="button"
        tabindex="0"
        data-item-link
        @click.stop="openItem('{{ $item['key'] }}')"
        @keydown.enter="openItem('{{ $item['key'] }}')"
        title="{{ $item['name'] }}"
        {{ $attributes->class($linkClasses) }}
    >{{ $item['name'] }}</span>
@else
    <span title="{{ $item['name'] }}" {{ $attributes->class($classes) }}>{{ $item['name'] }}</span>
@endif
