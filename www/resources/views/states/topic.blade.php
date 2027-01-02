@extends('layout.legacy')
@use('OpenAustralia\TWFY\Enums\HansardType')

@section('content')
<x-states.card>
<x-states.header :chamber="$chamber" :trail="[['Debates', route('hansard', ['state' => $chamber->state()->value, 'house' => $chamber->slug()], false)], [$date->format('j F Y'), $dayUrl], [$entry['title'], null]]" :section="$entry['section']" :title="$entry['title']">
<a href="{{ $dayUrl }}" class="!text-white !underline hover:!no-underline" title="See everything debated this day">{{ $date->format('l j F Y') }}</a>
</x-states.header>

@if ($isProof)
@include('hansard.proof-notice', ['flush' => true])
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
