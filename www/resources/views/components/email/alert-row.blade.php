{{-- One alert in a list: what it follows, how much it found, and anything in the slot under that. --}}
@props(['section', 'href'])
<tr>
<td class="stack" valign="top" style="padding:10px 12px 4px 0;border-top:1px solid #e2e8f0;font-size:16px"><a href="{{ $href }}" style="font-weight:600;color:#115e59">{{ $section->label() }}</a></td>
<td class="stack under" valign="top" align="right" style="padding:10px 0;border-top:1px solid #e2e8f0;font-size:14px;color:#475569">{{ $section->summary() }}{{ $slot }}</td>
</tr>
