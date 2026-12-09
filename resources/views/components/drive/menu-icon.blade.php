@props(['name'])
<svg {{ $attributes->class('menu-icon') }} aria-hidden="true"><use href="#menu-{{ $name }}" /></svg>
