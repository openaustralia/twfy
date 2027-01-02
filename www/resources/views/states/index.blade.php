@extends('layout.legacy')

@section('content')
<x-states.card>
<div class="flex flex-wrap items-center justify-between gap-x-12 gap-y-6">
<div class="max-w-[660px] flex-[1_1_320px]">
<h1 class="!m-0 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">State and territory parliaments</h1>
<p class="!m-0 !mt-3 text-lg leading-relaxed text-slate-800">These are the people who sit in each one. Choose a face to go to their page.</p>
</div>
<x-states.map class="max-w-[460px] flex-[0_1_460px]" />
</div>

<nav aria-label="Jump to a parliament" class="flex flex-wrap gap-x-5 border-0 border-y border-solid border-slate-200 py-2">
@foreach ($states as ['state' => $state])
<a href="#{{ $state->value }}" aria-label="{{ $state->title() }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold !text-teal-800 !no-underline hover:!underline"><img src="{{ $state->flagUrl() }}" alt="" width="32" height="16" class="h-4 w-8 flex-none rounded-sm">{{ $state->abbreviation() }}</a>
@endforeach
</nav>

<div class="grid gap-8 lg:grid-cols-2">
@foreach ($states as ['state' => $state, 'theme' => $theme, 'calendar' => $calendar, 'houses' => $houses])
<section id="{{ $state->value }}" aria-labelledby="{{ $state->value }}-name" class="min-w-0 scroll-mt-4 rounded-2xl bg-white shadow-md ring-1 ring-slate-200 {{ $state->isTerritory() ? '' : 'lg:col-span-2' }}">
<div class="box-border flex min-h-16 flex-wrap items-center justify-between gap-x-6 gap-y-1 rounded-t-2xl {{ $state->isLoaded() ? $theme->hero : 'bg-slate-600' }} px-6 py-3 !text-white">
<h2 id="{{ $state->value }}-name" class="!m-0 flex items-center gap-3.5 !p-0 text-[22px] font-bold !leading-tight !text-white"><img src="{{ $state->flagUrl() }}" alt="" width="48" height="24" class="h-6 w-12 flex-none rounded-sm ring-1 ring-white/50">{{ $state->title() }}</h2>
@if ($calendar)
<a href="{{ $calendar }}" class="inline-flex min-h-10 items-center gap-2 text-sm font-semibold !text-white !underline hover:!no-underline"><x-icon path="M4 6h16v14H4zM4 11h16M8 3v5M16 3v5" size="18" />Debate calendar<span class="sr-only">, {{ $state->title() }}</span></a>
@endif
@if ($state->note())
<p class="!m-0 text-sm">{{ $state->note() }}</p>
@endif
</div>
<div class="flex flex-wrap gap-x-10 gap-y-8 p-6">
@foreach ($houses as $house)
@include('states.house', $house + ['flex' => max(1, $house['members']->count())])
@endforeach
@unless ($state->isLoaded())
<p class="!m-0 text-sm text-slate-800">We haven't added Queensland's members yet. You can find them on the <a href="https://www.parliament.qld.gov.au/members/current-members/member-list">Queensland Parliament website</a>.</p>
@endunless
</div>
</section>
@endforeach
</div>
</x-states.card>
@endsection
