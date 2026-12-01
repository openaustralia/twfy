@extends('layout.legacy')

@section('content')
<div class="mx-auto max-w-[1280px] px-4 pb-12 pt-6 md:px-8">
<div class="rounded-2xl bg-slate-50 p-3 md:p-6">
<div class="space-y-8 rounded-2xl bg-white p-6 shadow-lg md:p-8">
<div>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">State parliaments</h2>
<div class="mt-3 max-w-3xl space-y-3 text-base leading-[1.75] text-slate-800">
<p>We are adding the state and territory parliaments, so you can read what is said in them alongside the federal Parliament.</p>
<p>New South Wales is first. Hansard is the official record of what is said in a parliament. Each parliament publishes its own in its own way, so we add them one at a time.</p>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

<section aria-labelledby="nsw">
<p class="text-sm font-semibold uppercase tracking-wide text-teal-700">New South Wales</p>
<h3 id="nsw" class="mt-1 text-2xl font-bold text-slate-900">Debates loaded so far</h3>
@forelse ($days as $day)
<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-0 border-t border-solid border-slate-200 pt-4">
<p class="w-56 font-semibold text-slate-900">{{ $day['date']->format('l j F Y') }}</p>
@foreach ($day['chambers'] as $chamber)
<a href="{{ $chamber['url'] }}" class="text-base font-medium !text-teal-700 underline hover:!text-teal-900">{{ $chamber['name'] }}</a>
<span class="-ml-3 text-sm text-slate-500">{{ number_format($chamber['items']) }} items</span>
@endforeach
</div>
@empty
<p class="mt-4 text-base text-slate-800">No New South Wales debates have been loaded yet.</p>
@endforelse
</section>
</div>
</div>
</div>
@endsection
