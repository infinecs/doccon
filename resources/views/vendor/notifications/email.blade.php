{{-- Every email uses this, including password resets. The extras come from SystemMail. --}}
<x-mail::message>
@isset($status)
<x-mail::status :label="$status['label']" :tone="$status['tone']" />

@endisset
# {{ $subject ?? config('app.name') }}

{{ $greeting ?? __('Hello,') }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@if (! empty($details))
<x-mail::details :rows="$details" />

@endif
@isset($quote)
<x-mail::quote :title="$quote['title']" :text="$quote['text']" />

@endisset
@isset($actionText)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

@endisset
@foreach ($outroLines as $line)
{{ $line }}

@endforeach
@if (! empty($salutation))
{{ $salutation }}
@else
{{ __('Regards,') }}<br>
**{{ config('app.name') }}**
@endif

@isset($actionText)
<x-slot:subcopy>
{{ __('If the button doesn\'t work, copy this link into your browser:') }}<br>
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
