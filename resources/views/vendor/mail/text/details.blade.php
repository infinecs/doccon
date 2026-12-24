@props(['rows'])
@foreach ($rows as $name => $value)
{{ $name }}: {{ $value }}
@endforeach
