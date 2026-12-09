@props(['key'])
<button type="button" @click.stop="openMenuBelow('{{ $key }}', $el)" title="More actions" aria-label="More actions" class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600">
    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 5.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 11.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5ZM10 17.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z" /></svg>
</button>
