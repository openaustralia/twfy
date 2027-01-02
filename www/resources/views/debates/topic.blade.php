@extends('layout.legacy')
@use('OpenAustralia\TWFY\Enums\HansardType')

@section('content')
<x-states.card>
@php
$trail = [[$section['title'], $section['url']], [$title, $single ? $topicUrl : null]];
if ($single) {
    $trail[] = [$items->first()->speaker?->full_name ?? 'Procedure', null];
}
$speeches = $items->where('htype', HansardType::Speech->value)->count();
$lastTime = null;
$about = 'This is a transcript of what was said in the ' . $house->title() . ' on ' . $date->format('l j F Y') . ', in the section called ' . $section['title'] . '.';
@endphp
<x-debates.header :house="$house" :date="$date" :trail="$trail" :lead="$single ? null : $speeches . ' ' . \Illuminate\Support\Str::plural('speech', $speeches) . ' by ' . count($people) . ' ' . (count($people) === 1 ? 'member' : 'members')" :people="$single ? [] : $people" :links="[['All ' . $section['title'] . ' on ' . $date->format('l j F Y'), $section['url']]]" />

<div class="lg:grid lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-10">
<div class="min-w-0 space-y-8">
<h2 class="!m-0 !p-0 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight text-slate-900">{{ $title }}</h2>
@include('debates.neighbours', ['noun' => $single ? 'speech' : 'debate'])

@if ($isProof)
@include('hansard.proof-notice', ['flush' => true])
@endif

@if ($single && $topicUrl)
<p class="!mb-0 rounded-md bg-slate-100 px-4 py-3 text-base text-slate-800">This is one speech from a longer debate. <a href="{{ $topicUrl }}#{{ $items->first()->anchor }}" class="font-semibold {{ $theme->link }} underline hover:no-underline">See the whole debate</a></p>
@endif

<nav aria-label="Where this debate is" class="sticky top-0 z-10 rounded-md {{ $theme->hero }} px-4 py-2 text-sm font-semibold !text-white shadow-md">
<ol class="!m-0 flex list-none flex-wrap items-center gap-x-2 gap-y-1 !p-0">
<li class="!m-0"><a href="{{ $house->yearUrl() }}" class="!text-white !no-underline hover:!underline">{{ $house->title() }}</a></li>
<li class="!m-0" aria-hidden="true">·</li>
<li class="!m-0"><a href="{{ $dayUrl }}" class="!text-white !no-underline hover:!underline">{{ $date->format('l j F Y') }}</a></li>
<li class="!m-0" aria-hidden="true">·</li>
<li class="!m-0"><a href="{{ $section['url'] }}" class="!text-white !no-underline hover:!underline">{{ $section['title'] }}</a></li>
<li class="!m-0" aria-hidden="true">&rsaquo;</li>
<li class="!m-0 min-w-0 truncate font-normal">@if ($single && $topicUrl)<a href="{{ $topicUrl }}" class="!text-white !no-underline hover:!underline">{{ $title }}</a>@else{{ $title }}@endif</li>
</ol>
</nav>

@forelse ($items as $item)
@switch($item->type)
@case(HansardType::MinorHeading)
<h4 id="{{ $item->anchor }}" class="scroll-mt-16 text-xl font-semibold {{ $theme->link }}">{!! $bodies[$item->epobject_id] !!}</h4>
@break
@case(HansardType::Speech)
@php
$time = substr((string) $item->htime, 0, 5);
$showTime = $item->htime && $time !== '00:00' && $time !== $lastTime;
$lastTime = $time;
@endphp
@include('debates.speech', ['speech' => $item, 'body' => $bodies[$item->epobject_id], 'showTime' => $showTime])
@break
@default
@include('debates.procedural', ['item' => $item, 'body' => $bodies[$item->epobject_id]])
@endswitch
@empty
<p class="!m-0 py-3 text-base text-slate-800">Nothing was said under this heading.</p>
@endforelse

@include('debates.neighbours', ['noun' => $single ? 'speech' : 'debate', 'bottom' => true])
</div>
@include('debates.sidebar', ['about' => $about])
</div>
</x-states.card>
@endsection
