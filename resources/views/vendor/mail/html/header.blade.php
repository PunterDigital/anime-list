@props(['url'])
{{-- The mark and the name, as in the site's header. The name is text, so it's there without pictures too. --}}
<tr>
<td class="header">
<table cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="mark" width="42"><a href="{{ $url }}"><img src="{{ $url }}/icons/shiori-96.jpg" width="32" height="32" alt=""></a></td>
<td class="name"><a href="{{ $url }}">{!! $slot !!}</a></td>
</tr>
</table>
</td>
</tr>
