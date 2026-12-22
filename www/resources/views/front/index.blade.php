{{-- The front page. --}}
@extends('layout.legacy')

@section('content')
{{-- The spacing the legacy stripe-side wrapper gave. --}}
<div class="bg-white pb-[3em] pt-[1em]">
@if ($recessMessage !== '')
<p id="warning" class="!box-border !w-[calc(100vw-2rem)]">{{ $recessMessage }}</p>
@endif
@include('front.search-hero')
@include('front.feature-row')
<section class="mx-4 mb-12 md:mx-8">
    <h2 class="mb-1 text-center text-3xl font-bold text-slate-900">Latest Activity in Australian Parliament</h2>
    <p class="mb-8 text-center text-slate-600">The full day's business from the House and the Senate.</p>
    <div class="mx-auto grid max-w-5xl grid-cols-1 gap-8 md:grid-cols-2">
        @foreach ($columns as $column)
            @include('front.latest-activity-column', $column)
        @endforeach
    </div>
</section>
@include('front.about-this-site')
</div>
@endsection
