@extends('layout.legacy')

@section('content')
<x-page>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Choose your electorate</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">{{ $postcode }} is in more than one electorate. Which one do you live in?</p>
<ul class="!m-0 !mb-8 flex max-w-[640px] list-none flex-col gap-2 !p-0">
@foreach ($electorates as $electorate => $member)
<li class="!m-0"><a href="{{ WEBPATH }}mp/?{{ http_build_query(['pc' => $postcode, 'c' => $electorate]) }}" class="flex min-h-[44px] items-center justify-between gap-3 rounded-xl bg-white px-5 py-3 shadow !no-underline hover:bg-teal-50"><span class="text-base font-semibold text-slate-900">{{ $electorate }}</span>@if ($member)<span class="text-base text-slate-600">{{ $member->full_name }}</span>@endif</a></li>
@endforeach
</ul>
<h2 class="!m-0 !mb-3 !p-0 text-xl font-bold text-slate-900">Try another postcode</h2>
@include('members.postcode-form', ['postcode' => ''])
</x-page>
@endsection
