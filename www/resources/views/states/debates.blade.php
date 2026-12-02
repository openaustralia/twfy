@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<p class="text-sm font-semibold uppercase tracking-wide text-teal-700">New South Wales</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $chamber->title() }} debates</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ route('states.index') }}" class="!text-slate-600 !no-underline hover:!text-teal-700">State parliaments</a>
<span aria-hidden="true">&middot;</span>
<a href="{{ route('states.nsw.members', $chamber->slug()) }}" class="!text-slate-600 !no-underline hover:!text-teal-700">Members</a>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

<section aria-label="Sitting days">
@forelse ($days as $day)
<div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-0 border-t border-solid border-slate-200 py-3 first:border-t-0">
<a href="{{ $day['url'] }}" class="w-56 font-semibold !text-teal-700 underline hover:!text-teal-900">{{ $day['date']->format('l j F Y') }}</a>
<span class="text-sm text-slate-500">{{ number_format($day['items']) }} items</span>
</div>
@empty
<p class="text-base text-slate-800">No {{ $chamber->title() }} debates have been loaded yet.</p>
@endforelse
</section>
</x-states.card>
@endsection
