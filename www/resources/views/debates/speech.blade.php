{{-- One speech. $speech is a Hansard row with its speaker loaded, $body its HTML, already escaped by the loader, $showTime whether to show when it was said, and $topicUrl the whole debate's address, if there is one. The g anchor is where legacy links to the speech point. --}}
@php
$speaker = $speech->speaker;
$profile = $speaker?->profile_url;
$marked = $speaker && ($highlight['member'] === $speaker->member_id || $highlight['person'] === $speaker->person_id);
$interjection = !$speaker && preg_match('/\binterjecting\b/i', $body);
$about = $speaker ? implode(', ', array_filter([$speaker->isPresidingOfficer() ? null : $speaker->display_constituency, $speaker->party_name])) : '';
@endphp
<div id="{{ $speech->anchor }}" @class([
    'flex scroll-mt-16 items-start gap-5',
    'border-0 border-l-4 border-solid -ml-4 pl-4 ' . $theme->rule => $marked,
    'border-0 border-l-4 border-solid border-amber-400 bg-amber-50/60 rounded-r-lg -ml-4 py-2 pl-4' => $interjection,
])>
@if ($profile)
<a href="{{ $profile }}" aria-hidden="true" tabindex="-1" class="flex h-16 w-16 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-200 text-lg font-semibold !text-slate-600 !no-underline">@if ($speaker->avatar_url)<img src="{{ $speaker->avatar_url }}" alt="" width="64" height="64" class="h-16 w-16 object-cover object-top">@else{{ $speaker->initials }}@endif</a>
@else
<div class="h-16 w-16 flex-shrink-0 rounded-full bg-slate-200"></div>
@endif
<div class="min-w-0 flex-grow">
<span id="g{{ \Illuminate\Support\Str::after($speech->anchor, '.') }}" class="block scroll-mt-16"></span>
@if ($speaker)
<p class="mb-3 text-lg">
<a href="{{ $profile }}" class="font-bold !text-slate-900 !underline hover:!no-underline">{{ $speaker->full_name }}</a>
@if ($about !== '')
<span class="text-slate-500">({{ $about }})</span>
@endif
</p>
@elseif ($interjection)
<p class="mb-2 text-xs font-medium uppercase tracking-wide text-amber-700">Unidentified interjection - Hansard doesn't record who said this</p>
@elseif ($house->state())
<p class="mb-3 text-lg font-bold text-slate-900">Unknown speaker</p>
@endif
@if ($showTime)
<p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">{{ \Illuminate\Support\Carbon::parse($speech->htime)->format('g:i a') }}</p>
@endif
<div @class([
    'text-base leading-[1.75] [&_p]:mb-4 [&_p:last-child]:mb-0 [&_.hi]:bg-amber-200',
    $house->house === \OpenAustralia\TWFY\Enums\House::Senate ? '[&_a]:!text-rose-900' : '[&_a]:!text-teal-700',
    '[&_.moved]:font-semibold [&_.moved]:text-emerald-700 [&_.italic]:italic [&_.italic]:text-emerald-700 [&_.indentitalic]:ml-[4em] [&_.indentitalic]:italic [&_.indentitalic]:text-emerald-700',
    'italic text-slate-500' => $interjection,
    'text-slate-800' => !$interjection,
])>{!! $body !!}</div>
<p class="!m-0 !mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm text-slate-500">
<span>Link to this speech:</span>
@if ($topicUrl)
<a href="{{ $topicUrl }}#{{ $speech->anchor }}" class="!text-slate-600 !underline hover:!no-underline" title="This speech in the whole debate">In context</a>
@endif
<a href="{{ $house->itemUrl($speech->anchor) }}" class="!text-slate-600 !underline hover:!no-underline" title="This speech on a page of its own">On its own</a>
@if ($speech->source_url)
<span aria-hidden="true">·</span>
<a href="{{ $speech->source_url }}" class="!text-slate-600 !underline hover:!no-underline" title="Where this text comes from">Hansard source</a>
@endif
</p>
</div>
</div>
