{{-- One federal speech. $speech is a Hansard row with its speaker loaded, $body its HTML, already escaped by the loader, and $showTime whether to show when it was said. --}}
@php
$speaker = $speech->speaker;
$profile = $speaker?->profile_url;
$marked = $speaker && ($highlight['member'] === $speaker->member_id || $highlight['person'] === $speaker->person_id);
$interjection = !$speaker && preg_match('/\binterjecting\b/i', $body);
$about = $speaker ? implode(', ', array_filter([$speaker->isPresidingOfficer() ? null : $speaker->display_constituency, $speaker->party_name])) : '';
@endphp
<div id="{{ $speech->anchor }}" @class([
    'flex items-start gap-5',
    'border-0 border-l-4 border-solid border-teal-700 -ml-4 pl-4' => $marked,
    'border-0 border-l-4 border-solid border-amber-400 bg-amber-50/60 rounded-r-lg -ml-4 py-2 pl-4' => $interjection,
])>
@if ($profile)
<a href="{{ $profile }}" aria-hidden="true" tabindex="-1" class="flex h-16 w-16 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-200 text-lg font-semibold !text-slate-600 !no-underline">@if ($speaker->avatar_url)<img src="{{ $speaker->avatar_url }}" alt="" width="64" height="64" class="h-16 w-16 object-cover object-top">@else{{ $speaker->initials }}@endif</a>
@else
<div class="h-16 w-16 flex-shrink-0 rounded-full bg-slate-200"></div>
@endif
<div class="min-w-0 flex-grow">
@if ($speaker)
<p class="mb-3 text-lg">
<a href="{{ $profile }}" class="font-bold !text-slate-900 !underline hover:!text-teal-700">{{ $speaker->full_name }}</a>
@if ($about !== '')
<span class="text-slate-500">({{ $about }})</span>
@endif
</p>
@elseif ($interjection)
<p class="mb-2 text-xs font-medium uppercase tracking-wide text-amber-700">Unidentified interjection - Hansard doesn't record who said this</p>
@endif
@if ($showTime)
<p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">{{ \Illuminate\Support\Carbon::parse($speech->htime)->format('g:i a') }}</p>
@endif
<div @class([
    'text-base leading-[1.75] [&_p]:mb-4 [&_p:last-child]:mb-0 [&_.hi]:bg-amber-200 [&_a]:!text-teal-700',
    '[&_.moved]:font-semibold [&_.moved]:text-emerald-700 [&_.italic]:italic [&_.italic]:text-emerald-700 [&_.indentitalic]:ml-[4em] [&_.indentitalic]:italic [&_.indentitalic]:text-emerald-700',
    'italic text-slate-500' => $interjection,
    'text-slate-800' => !$interjection,
])>{!! $body !!}</div>
<p class="!m-0 !mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
@if ($speech->source_url)
<a href="{{ $speech->source_url }}" class="!text-slate-500 !no-underline hover:!text-teal-700" title="The source of this piece of text">Hansard source</a>
@endif
<a href="{{ $house->debateUrl($speech->anchor) }}" class="!text-slate-500 !no-underline hover:!text-teal-700" title="Copy this address to link straight to this speech">Link to this</a>
</p>
</div>
</div>
