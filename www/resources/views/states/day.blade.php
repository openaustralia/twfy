@extends('layout.legacy')

@section('content')
<div class="mx-auto max-w-[1280px] px-4 pb-12 pt-6 md:px-8">
<div class="rounded-2xl bg-slate-50 p-3 md:p-6">
<div class="space-y-8 rounded-2xl bg-white p-6 shadow-lg md:p-8">
<div>
<p class="text-sm font-semibold uppercase tracking-wide text-teal-700">
New South Wales
<span aria-hidden="true" class="text-teal-700/50">&middot;</span>
{{ $chamber }}
</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $date->format('l j F Y') }}</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ route('states.index') }}" class="!text-slate-600 !no-underline hover:!text-teal-700" title="See all the days loaded">All loaded days</a>
<span aria-hidden="true">&middot;</span>
<span class="inline-flex items-center gap-1">
<x-icon class="h-4 w-4 text-slate-400" path="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75Z" :size="16"/>
{{ $chamber }}
</span>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

@if ($isProof)
@include('hansard.proof-notice')
@endif

@foreach ($items as $item)
@switch($item->htype)
@case(10)
<h3 id="{{ $item->anchor }}" class="border-0 border-t border-solid border-slate-200 pt-6 text-2xl font-bold text-slate-900">{!! $item->epobject->body !!}</h3>
@break
@case(11)
<h4 id="{{ $item->anchor }}" class="text-xl font-semibold text-teal-700">{!! $item->epobject->body !!}</h4>
@break
@case(12)
@include('states.speech', ['speech' => $item])
@break
@default
@include('states.procedural', ['item' => $item])
@endswitch
@endforeach
</div>
</div>
</div>
@endsection
