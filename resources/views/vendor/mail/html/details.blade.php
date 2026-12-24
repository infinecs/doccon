@props(['rows'])
<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($rows as $name => $value)
<tr>
<td class="details-name" width="130" valign="top">{{ $name }}</td>
<td class="details-value" valign="top">{{ preg_replace('/\s+/', ' ', $value) }}</td>
</tr>
@endforeach
</table>
