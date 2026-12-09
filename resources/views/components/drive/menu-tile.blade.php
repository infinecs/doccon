@props(['icon'])
{{-- One of the quick actions along the top of the Drive menu. --}}
<button type="button" role="menuitem" {{ $attributes->class('menu-tile') }}>
    <x-drive.menu-icon :name="$icon" />
    <span>{{ $slot }}</span>
</button>
