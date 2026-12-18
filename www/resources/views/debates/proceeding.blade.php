@extends('layout.legacy')

@section('content')
<x-states.card>
@php
$about = 'These are the topics debated in the ' . $house->title() . ' on ' . $date->format('l j F Y') . ', in the section called ' . $title . '.';
@endphp
<x-debates.header :house="$house" :date="$date" :trail="[[$title, null]]" :lead="count($topics) . ' ' . \Illuminate\Support\Str::plural('topic', count($topics)) . ' · ' . number_format(array_sum(array_column($topics, 'speeches')) + $direct) . ' ' . \Illuminate\Support\Str::plural('speech', array_sum(array_column($topics, 'speeches')) + $direct)" />

<div class="lg:grid lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-10">
<div class="min-w-0 space-y-8">
<h2 class="!m-0 !p-0 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight text-slate-900">{{ $title }}</h2>
@include('debates.neighbours', ['noun' => 'section'])

@if ($isProof)
@include('hansard.proof-notice', ['flush' => true])
@endif

@forelse ($entries as $group)
@if ($group['topics'])
<section aria-label="Topics">
<ul class="!m-0 list-none !p-0">
@foreach ($group['entries'] as $topic)
<li class="!m-0 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-0 border-b border-solid border-slate-200 py-3">
<span class="min-w-0 flex-[1_1_320px]">
<a href="{{ $topic['url'] }}" class="block text-lg font-semibold {{ $theme->link }} underline hover:no-underline">{{ $topic['title'] }}</a>
<span class="mt-0.5 block text-sm text-slate-500">{{ $topic['speeches'] }} {{ \Illuminate\Support\Str::plural('speech', $topic['speeches']) }}</span>
</span>
@if ($topic['people'] !== [])
<x-debates.faces size="small" :people="$topic['people']" :max="6" :label="count($topic['people']) . ' ' . (count($topic['people']) === 1 ? 'member' : 'members') . ' spoke'" />
@endif
</li>
@endforeach
</ul>
</section>
@else
@php
$lastTime = null;
@endphp
@foreach ($group['entries'] as $item)
@if ($item->type === \OpenAustralia\TWFY\Enums\HansardType::Speech)
@php
$time = substr((string) $item->htime, 0, 5);
$showTime = $item->htime && $time !== '00:00' && $time !== $lastTime;
$lastTime = $time;
@endphp
@include('debates.speech', ['speech' => $item, 'body' => $bodies[$item->epobject_id], 'showTime' => $showTime])
@else
@include('debates.procedural', ['item' => $item, 'body' => $bodies[$item->epobject_id]])
@endif
@endforeach
@endif
@empty
<p class="!m-0 py-3 text-base text-slate-800">Nothing was said under this heading.</p>
@endforelse

@include('debates.neighbours', ['noun' => 'section', 'bottom' => true])
</div>
@include('debates.sidebar', ['about' => $about])
</div>
</x-states.card>
@endsection
