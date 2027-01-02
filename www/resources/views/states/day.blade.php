@extends('layout.legacy')

@section('content')
<x-states.card>
<x-states.header :chamber="$chamber" :trail="[['Debates', route('hansard', ['state' => $chamber->state()->value, 'house' => $chamber->slug()], false)], [$date->format('j F Y'), null]]" :title="$date->format('l j F Y')">
<a href="{{ route('hansard', ['state' => $chamber->state()->value, 'house' => $chamber->slug()]) }}" class="!text-white !underline hover:!no-underline" title="See all the days loaded">All {{ $chamber->title() }} debates</a>
</x-states.header>

@if ($isProof)
@include('hansard.proof-notice', ['flush' => true])
@endif

<section aria-label="Contents">
@foreach ($proceedings as $proceeding)
<h3 id="proceeding-{{ $proceeding['id'] }}" class="{{ $loop->first ? '' : 'border-0 border-t border-solid border-slate-200 pt-6 ' }}text-2xl font-bold text-slate-900">{{ $proceeding['name'] }}</h3>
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
