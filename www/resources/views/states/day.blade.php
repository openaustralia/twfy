@extends('layout.legacy')
@use('OpenAustralia\TWFY\Enums\HansardType')

@section('content')
<x-states.card>
<div>
<p class="text-lg font-bold uppercase tracking-wide text-teal-700">{{ $chamber }}</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $date->format('l j F Y') }}</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ route('states.index') }}" class="!text-slate-600 !no-underline hover:!text-teal-700" title="See all the days loaded">All loaded days</a>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

@if ($isProof)
@include('hansard.proof-notice')
@endif

@foreach ($items as $item)
@switch($item->type)
@case(HansardType::MajorHeading)
<h3 id="{{ $item->anchor }}" class="border-0 border-t border-solid border-slate-200 pt-6 text-2xl font-bold text-slate-900">{!! $item->epobject->body !!}</h3>
@break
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
</x-states.card>
@endsection
