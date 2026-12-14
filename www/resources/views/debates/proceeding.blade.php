@extends('layout.legacy')

@section('content')
<x-states.card>
<x-debates.header :house="$house" :date="$date" :trail="[[$title, null]]" :title="$title" :about="'These are the topics debated in the ' . $house->title() . ' on ' . $date->format('l j F Y') . ', in the section called ' . $title . '.'" :lead="count($topics) . ' ' . \Illuminate\Support\Str::plural('topic', count($topics)) . ' · ' . number_format(array_sum(array_column($topics, 'speeches'))) . ' ' . \Illuminate\Support\Str::plural('speech', array_sum(array_column($topics, 'speeches')))">
<a href="{{ $weekUrl }}" class="!text-white !underline hover:!no-underline" title="See every debate that week">All debates that week</a>
</x-debates.header>

@if ($isProof)
@include('hansard.proof-notice')
@endif

<section aria-label="Topics">
<ul class="!m-0 list-none !p-0">
@forelse ($topics as $topic)
<li class="!m-0 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-0 border-b border-solid border-slate-200 py-3">
<span class="min-w-0 flex-[1_1_320px]">
<a href="{{ $topic['url'] }}" class="text-lg font-semibold !text-teal-700 underline hover:!text-teal-900">{{ $topic['title'] }}</a>
<span class="ml-2 text-sm text-slate-500">{{ $topic['speeches'] }} {{ \Illuminate\Support\Str::plural('speech', $topic['speeches']) }}</span>
</span>
@if ($topic['people'] !== [])
<x-debates.faces size="small" :people="$topic['people']" :max="6" :label="count($topic['people']) . ' ' . (count($topic['people']) === 1 ? 'member' : 'members') . ' spoke'" />
@endif
</li>
@empty
<li class="!m-0 py-3 text-base text-slate-800">Nothing was said under this heading.</li>
@endforelse
</ul>
</section>

@include('debates.neighbours', ['label' => 'Other proceedings this day'])
</x-states.card>
@endsection
