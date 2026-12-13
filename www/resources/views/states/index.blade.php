@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">State parliaments</h2>
<div class="mt-3 max-w-3xl space-y-3 text-base leading-[1.75] text-slate-800">
<p>We are adding the state and territory parliaments, so you can read what is said in them alongside the federal Parliament.</p>
<p>New South Wales, Victoria and South Australia are first. Hansard is the official record of what is said in a parliament. Each parliament publishes its own in its own way, so we add them one at a time.</p>
</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>

<section aria-labelledby="parliaments">
<h3 id="parliaments" class="text-2xl font-bold text-slate-900">States and territories</h3>
<ul class="m-0 mt-4 grid list-none gap-4 p-0 sm:grid-cols-2 lg:grid-cols-4">
@foreach ($states as $state)
<li id="{{ $state['id'] }}" class="relative overflow-hidden rounded-xl border border-solid {{ $state['loaded'] ? $state['theme']->rule . ' bg-white' : 'border-slate-200 bg-slate-50' }}">
<div aria-hidden="true" class="h-2 {{ $state['theme']->hero }}"></div>
@if ($state['blocked'])
<x-states.ribbon :id="'blocked-' . $state['id']" label="Blocked" :reason="$state['blocked']" colour="bg-red-700" icon="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z">Why {{ $state['name'] }} is blocked</x-states.ribbon>
@elseif ($state['manual'])
<x-states.ribbon :id="'manual-' . $state['id']" label="Manual only" :reason="$state['manual']" colour="bg-amber-700" icon="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z">Why {{ $state['name'] }} is manual only</x-states.ribbon>
@endif
<div class="p-4">
<h4 class="flex items-center gap-3 text-lg font-bold {{ $state['loaded'] ? 'text-slate-900' : 'text-slate-400' }}">
<img class="h-6 w-12 flex-none rounded-sm {{ $state['loaded'] ? '' : 'opacity-50 grayscale' }}" src="{{ $state['flag'] }}" alt="" width="48" height="24">
{{ $state['name'] }}
</h4>
<p class="mt-1 text-xs font-semibold uppercase tracking-wide {{ $state['loaded'] ? $state['theme']->link : 'text-slate-500' }}">{{ $state['loaded'] ? 'Debates available' : 'Not added yet' }}</p>
<ul class="m-0 mt-3 list-none space-y-3 p-0">
@foreach ($state['houses'] as $house)
<li>
<p class="flex flex-wrap items-center gap-x-3 font-semibold {{ $state['loaded'] ? 'text-slate-900' : 'text-slate-400' }}">{{ $house['name'] }}
@if ($house['upper'] !== null)
<x-states.house-level class="{{ $state['loaded'] ? '!text-slate-600' : '!text-slate-400' }}" :upper="$house['upper']" />
@endif
</p>
<p class="mt-1 flex gap-4 text-sm">
@if ($house['debates'])
<a href="{{ $house['debates'] }}" class="font-medium {{ $state['theme']->link }} underline hover:no-underline">Debates</a>
<a href="{{ $house['members'] }}" class="font-medium {{ $state['theme']->link }} underline hover:no-underline">Members</a>
@else
<span class="text-slate-400" aria-disabled="true">Debates</span>
<span class="text-slate-400" aria-disabled="true">Members</span>
@endif
</p>
</li>
@endforeach
</ul>
</div>
</li>
@endforeach
</ul>
</section>
</x-states.card>
@endsection
