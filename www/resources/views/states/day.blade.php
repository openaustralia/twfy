@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<p class="text-lg font-bold uppercase tracking-wide text-teal-700">{{ $chamber->title() }}</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $date->format('l j F Y') }}</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ route('states.nsw.debates', $chamber->slug()) }}" class="!text-slate-600 !no-underline hover:!text-teal-700" title="See all the days loaded">All {{ $chamber->title() }} debates</a>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

@if ($isProof)
@include('hansard.proof-notice')
@endif

<section aria-label="Contents">
@foreach ($proceedings as $proceeding)
<h3 class="{{ $loop->first ? '' : 'border-0 border-t border-solid border-slate-200 pt-6 ' }}text-2xl font-bold text-slate-900">{{ $proceeding['name'] }}</h3>
<ul class="!m-0 !mt-3 list-none space-y-2 !p-0">
@foreach ($proceeding['topics'] as $topic)
<li class="!m-0 flex flex-wrap items-baseline justify-between gap-x-4">
<a href="{{ $topic['url'] }}" class="text-lg font-semibold !text-teal-700 underline hover:!text-teal-900">{{ $topic['title'] }}</a>
<span class="text-sm text-slate-500">{{ $topic['speeches'] }} {{ \Illuminate\Support\Str::plural('speech', $topic['speeches']) }}</span>
</li>
@endforeach
</ul>
@endforeach
</section>
</x-states.card>
@endsection
