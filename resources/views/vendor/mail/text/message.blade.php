<x-mail::layout>
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{ $slot }}

    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    <x-slot:footer>
        <x-mail::footer>
            This is an automatic message from {{ config('app.name') }}. Please don't reply to it.
            Choose which emails you get: {{ route('profile') }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
