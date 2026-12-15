@extends('layout.legacy')

@section('content')
<x-states.card>
@php
$about = 'These are the debates in the ' . $house->title() . ' on ' . $date->format('l j F Y') . ', in the order they happened.';
@endphp
<x-debates.header :house="$house" :date="$date" :lead="$speeches . ' ' . \Illuminate\Support\Str::plural('speech', $speeches) . ' by ' . count($people) . ' ' . (count($people) === 1 ? 'member' : 'members')" :people="$people" />

<div class="lg:grid lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-10">
<div class="min-w-0 space-y-8">
<h2 class="!m-0 !p-0 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight text-slate-900">{{ $date->format('l j F Y') }}</h2>
@include('debates.neighbours', ['noun' => 'sitting day'])

@if ($isProof)
@include('hansard.proof-notice', ['flush' => true])
@endif

<section aria-label="Contents" class="space-y-8">
@foreach ($sections as $section)
<div id="{{ $section['id'] }}" class="scroll-mt-16 {{ $loop->first ? '' : 'border-0 border-t border-solid border-slate-200 pt-6' }}">
<h3 class="!m-0 text-2xl font-bold"><a href="{{ $section['url'] }}" class="!text-slate-900 underline hover:no-underline">{{ $section['title'] }}</a></h3>
@if ($section['speeches'] > 0)
<p class="!m-0 !mt-1 text-sm text-slate-500">{{ $section['speeches'] }} {{ \Illuminate\Support\Str::plural('speech', $section['speeches']) }}</p>
@endif
@if ($section['opening'] !== '')
<p class="!m-0 !mt-2 text-[15px] leading-relaxed text-slate-600">{{ $section['opening'] }}</p>
@endif
@if ($section['topics'] !== [])
<ul class="!m-0 !mt-2 !ml-6 list-none !p-0">
@foreach ($section['topics'] as $topic)
<li class="!m-0 border-0 border-b border-solid border-slate-200 py-3 last:border-b-0">
<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
<span class="min-w-0 flex-[1_1_320px]">
<a href="{{ $topic['url'] }}" class="block text-lg font-semibold {{ $theme->link }} underline hover:no-underline">{{ $topic['title'] }}</a>
<span class="mt-0.5 block text-sm text-slate-500">{{ $topic['speeches'] }} {{ \Illuminate\Support\Str::plural('speech', $topic['speeches']) }}</span>
</span>
@if ($topic['people'] !== [])
<x-debates.faces size="small" :people="$topic['people']" :max="6" :label="count($topic['people']) . ' ' . (count($topic['people']) === 1 ? 'member' : 'members') . ' spoke'" />
@endif
</div>
@if ($topic['opening'] !== '')
<p class="!m-0 !mt-2 text-[15px] leading-relaxed text-slate-600">{{ $topic['opening'] }}</p>
@endif
</li>
@endforeach
</ul>
@endif
</div>
@endforeach
</section>

@include('debates.neighbours', ['noun' => 'sitting day', 'bottom' => true])
</div>
@include('debates.sidebar', ['about' => $about])
</div>
</x-states.card>
@endsection
