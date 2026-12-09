@props(['icon', 'danger' => false])
{{-- One row of the Drive menu. --}}
<button type="button" role="menuitem" {{ $attributes->class(['menu-item', 'menu-item-danger' => $danger]) }}>
    <x-drive.menu-icon :name="$icon" />
    <span class="flex-1 truncate">{{ $slot }}</span>
    {{ $badge ?? '' }}
</button>
