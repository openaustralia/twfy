{{-- One speech. $speech is a Hansard row with its epobject and speaker loaded. Its body is HTML the loader has already escaped. --}}
<div id="{{ $speech->anchor }}" class="flex items-start gap-5">
@php($profile = $speech->speaker?->profile_url)
@if ($profile)
<a href="{{ $profile }}" aria-hidden="true" tabindex="-1" class="flex h-16 w-16 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-200 text-lg font-semibold !text-slate-600 !no-underline">@if ($speech->speaker->avatar_url)<img src="{{ $speech->speaker->avatar_url }}" alt="" width="64" height="64" class="h-16 w-16 object-cover object-top">@else{{ $speech->speaker->initials }}@endif</a>
@else
<div class="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-full bg-slate-200 text-lg font-semibold text-slate-600"></div>
@endif
<div class="min-w-0 flex-grow">
<p class="mb-3 text-lg">
@if ($profile)
<a href="{{ $profile }}" class="font-bold !text-slate-900 !underline hover:!text-teal-700">{{ $speech->speaker->full_name }}</a>
@else
<span class="font-bold text-slate-900">Unknown speaker</span>
@endif
@if ($speech->speaker?->constituency)
<span class="text-slate-500">({{ $speech->speaker->constituency }})</span>
@endif
</p>
@if ($speech->htime)
<p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">{{ \Illuminate\Support\Carbon::parse($speech->htime)->format('g:i a') }}</p>
@endif
<div class="text-base leading-[1.75] text-slate-800 [&_p]:mb-4 [&_p:last-child]:mb-0">{!! $speech->epobject->body !!}</div>
</div>
</div>
