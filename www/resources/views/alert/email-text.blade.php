{{-- The alert email for mail apps that show plain text, so nothing here is escaped for HTML. The last two
paragraphs are governed wording, the same as in layout/footer.blade.php, and changing them needs CEO sign-off. --}}
@php
$rule = str_repeat('-', 60);
@endphp
{{ $count === 1 ? 'Your alert' : 'Your alerts' }} found new speeches
{{ $date->format('j F Y') }}

Here's what was said in Parliament about the people and words you
follow. Every speech links to the full record in Hansard.

@if ($count > 1)
IN THIS EMAIL
@foreach ($sections as $section)
{!! wordwrap('- '.$section->label().': '.lcfirst($section->summary()), 72, "\n  ") !!}
@endforeach

@if ($others)
YOUR OTHER ALERTS
These found new speeches too, but there wasn't room for them here.
@foreach ($others as $section)

{!! wordwrap('- '.$section->label().': '.lcfirst($section->summary()), 72, "\n  ") !!}
  See them: {!! $section->searchUrl() !!}
  Stop this alert: {!! $section->stopUrl() !!}
@endforeach

@endif
@endif
@foreach ($sections as $section)

{!! mb_strtoupper($section->title()) !!}
@if ($section->isPerson() && $section->words !== '')
Mentioning {!! $section->words !!}
@endif
@if ($section->role() !== '')
{!! $section->role() !!}
@endif
{!! $section->summary() !!}
{{ $rule }}

@foreach ($section->speeches() as $speech)
{!! wordwrap(($speech['debate'] !== '' ? $speech['debate'].': ' : '').$speech['title'], 72) !!}
{{ $speech['date']->format('j F Y') }}, {{ $speech['house']->title() }}
@if ($speech['text'] !== '')
{!! wordwrap(($speech['speaker'] !== '' ? $speech['speaker'].($speech['role'] !== '' ? " ({$speech['role']})" : '').': ' : '').$speech['text'], 72) !!}
@endif
Read it in Hansard:
{!! $speech['url'] !!}

@endforeach
@foreach ($section->more() as $more)
{!! $more['label'] !!}:
{!! $more['url'] !!}

@endforeach
{!! wordwrap('Stop alerts about '.$section->label().':', 72) !!}
{!! $section->stopUrl() !!}

@endforeach
============================================================

@if ($registered)
Manage your alerts:
@else
Want to change what you get? Join OpenAustralia.org.au to add, change
or stop your alerts in one place. It's free.
@endif
{!! $accountUrl !!}

Other collections from the OpenAustralia Foundation:
- Planning Alerts: https://www.planningalerts.org.au
- Right to Know: https://www.righttoknow.org.au
- They Vote for You: https://theyvoteforyou.org.au
- morph.io, for developers: https://morph.io

If you'd like to keep OpenAustralia.org.au running, you can make a
donation to the OpenAustralia Foundation. Donations are not tax
deductible. https://donate.oaf.org.au

You're getting this email because you set up alerts on
OpenAustralia.org.au. Unsubscribe from all alerts:
{!! $unsubscribeUrl !!}

OpenAustralia Foundation is a public digital online library and a
registered charity in Australia - company limited by guarantee.
ABN 24 138 089 942.

OpenAustralia Foundation acknowledges the traditional Owners of Country
throughout Australia and acknowledges their continuing connection to
land, waters and community. We pay our respects to the people, the
cultures and the Elders past and present.
