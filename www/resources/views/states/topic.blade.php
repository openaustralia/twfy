@extends('layout.legacy')
@use('OpenAustralia\TWFY\Enums\HansardType')

@section('content')
<x-states.card>
<div>
<p class="text-lg font-bold uppercase tracking-wide text-teal-700">{{ $chamber->title() }}</p>
<p class="mt-1 text-base font-semibold text-slate-600">{{ $entry['section'] }}</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $entry['title'] }}</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ $dayUrl }}" class="!text-slate-600 !no-underline hover:!text-teal-700" title="See everything debated this day">{{ $date->format('l j F Y') }}</a>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

@if ($isProof)
@include('hansard.proof-notice')
@endif

@foreach ($items as $item)
@switch($item->type)
@case(HansardType::MinorHeading)
<h4 id="{{ $item->anchor }}" class="text-xl font-semibold text-teal-700">{!! $item->epobject->body !!}</h4>
@break
@case(HansardType::Speech)
@include('states.speech', ['speech' => $item])
@break
@default
@include('states.procedural', ['item' => $item])
@endswitch
@endforeach

<nav aria-label="Other topics this day" class="flex flex-wrap justify-between gap-4 border-0 border-t border-solid border-slate-200 pt-6 text-base">
@if ($previous)
<a href="{{ $previous['url'] }}" rel="prev" class="!text-teal-700 underline hover:!text-teal-900">&larr; {{ $previous['title'] }}</a>
@else
<span></span>
@endif
@if ($next)
<a href="{{ $next['url'] }}" rel="next" class="ml-auto text-right !text-teal-700 underline hover:!text-teal-900">{{ $next['title'] }} &rarr;</a>
@endif
</nav>
</x-states.card>
@endsection
