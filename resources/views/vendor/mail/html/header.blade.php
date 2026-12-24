@props(['url'])
{{-- The logo's alt text is styled, as many email programs hide pictures at first. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ asset('images/logo.png') }}" class="logo" width="194" height="50" alt="Infinecs"></a>
<p class="system-name">{!! $slot !!}</p>
</td>
</tr>
