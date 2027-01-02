{{-- One house of a state or territory's parliament, with a face for each sitting member. $house is as StatesController::houses() gives it, and $flex is how wide to make it beside the other house. --}}
@php
$icons = [
    'joined' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-1a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v1M19 8v6M16 11h6',
    'left' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-1a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v1M16 11h6',
    'party' => 'M4 8h15M15 4l4 4-4 4M20 16H5M9 12l-4 4 4 4',
    'election' => 'M4 13h16v8H4zM8 13V4h8v9M10.5 8l1.2 1.2 2.3-2.7M9 17h6',
];
@endphp
<div data-house="{{ $name }}, {{ $state->title() }}" class="box-border min-w-0" style="flex: {{ $flex }} 1 290px">
<div class="flex flex-wrap items-baseline justify-between gap-x-4">
<h3 class="!m-0 !p-0 text-lg font-bold text-slate-900">{{ $name }}</h3>
@if ($url)
<a href="{{ $url }}" class="text-sm font-semibold {{ $theme->link }} underline hover:no-underline">All {{ $members->count() ?: '' }} members<span class="sr-only"> of the {{ $state->title() }} {{ $name }}</span></a>
@endif
</div>
@if ($upper === null)
<p class="!m-0 text-sm text-slate-600">One house only</p>
@else
<x-states.house-level class="!text-slate-600" :upper="$upper" />
@endif
@if ($change)
<p class="!m-0 !mt-3 flex items-start gap-2.5 text-sm text-slate-900"><x-icon :path="$icons[$change->kind]" class="mt-px text-slate-600" />
<span><span class="text-slate-600">Last change, {{ $change->date->format('j F Y') }}:</span> @if ($change->member)<a href="{{ $change->member->profile_url }}" data-opens="face-{{ $change->member->member_id }}" class="font-bold {{ $theme->link }} underline hover:no-underline">{{ $change->member->full_name }}</a> @endif<strong>{{ $change->text }}</strong></span></p>
@endif
@if ($sitting)
<a href="{{ $sitting['url'] }}" class="mt-1 inline-flex min-h-7 items-center gap-2.5 text-sm font-semibold {{ $theme->link }} underline hover:no-underline"><x-icon path="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />Last sitting, {{ $sitting['date']->format('j F Y') }}</a>
@endif
@if ($members->isNotEmpty())
<ul class="!m-0 !-ml-[3px] !mt-3.5 flex list-none flex-wrap !p-0">
@foreach ($members as $member)
<li class="!m-0 h-11 w-11">
<a id="face-{{ $member->member_id }}" href="{{ $member->profile_url }}" aria-label="{{ $member->full_name }}" data-facts-for="{{ json_encode($facts[$member->person_id]) }}" @if ($change?->kind === 'party' && $change->member?->is($member)) data-note="{{ ucfirst($change->text) }}, on {{ $change->date->format('j F Y') }}." @endif class="group relative box-border block h-11 w-11 rounded-full p-[3px] !no-underline hover:z-10 focus-visible:z-10">
@if ($member->photo_url)
<img src="{{ $member->photo_url }}" alt="" width="38" height="38" loading="lazy" class="block h-[38px] w-[38px] rounded-full {{ $theme->tint }} object-cover object-top">
@else
<span aria-hidden="true" class="flex h-[38px] w-[38px] items-center justify-center rounded-full {{ $theme->tint }} text-xs font-bold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $member->initials }}</span>
@endif
<span aria-hidden="true" class="pointer-events-none absolute bottom-[46px] left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded bg-slate-900 px-2.5 py-1 text-[13px] font-normal text-white group-hover:block group-focus-visible:block">{{ $member->full_name }}</span>
</a>
</li>
@endforeach
</ul>
@endif
</div>
