@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<p class="text-sm font-semibold uppercase tracking-wide text-teal-700">New South Wales</p>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $chamber->title() }} members</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">
<a href="{{ route('states.index') }}" class="!text-slate-600 !no-underline hover:!text-teal-700">State parliaments</a>
<span aria-hidden="true">&middot;</span>
<a href="{{ route('states.nsw.debates', $chamber->slug()) }}" class="!text-slate-600 !no-underline hover:!text-teal-700">Debates</a>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

<section aria-label="Members">
@forelse ($members as $member)
<div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-0 border-t border-solid border-slate-200 py-3 first:border-t-0">
<p class="w-64 font-semibold text-slate-900">{{ $member->full_name }}</p>
@if ($member->display_constituency !== '')
<p class="text-sm text-slate-600">{{ $member->display_constituency }}</p>
@endif
@if ($member->party_label !== '')
<p class="text-sm text-slate-500">{{ $member->party_label }}</p>
@endif
</div>
@empty
<p class="text-base text-slate-800">No {{ $chamber->title() }} members have been loaded yet.</p>
@endforelse
</section>
</x-states.card>
@endsection
