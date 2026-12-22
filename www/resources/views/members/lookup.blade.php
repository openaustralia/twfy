@extends('layout.legacy')

@section('content')
<x-page>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">{{ $heading ?? 'Find your Representative' }}</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">Enter your postcode to find who represents you in parliament.</p>
@include('members.postcode-form')
</x-page>
@endsection
