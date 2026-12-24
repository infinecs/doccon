@props(['title', 'text'])
<table class="quote" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="quote-content">
<p class="quote-title">{{ $title }}</p>
<p class="quote-text">{!! str_replace(["\r\n", "\r", "\n"], '<br>', e(trim($text))) !!}</p>
</td>
</tr>
</table>
