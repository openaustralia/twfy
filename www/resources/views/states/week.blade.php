@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<nav aria-label="Breadcrumb" class="text-sm text-slate-600"><a href="{{ route('states.index') }}" class="!text-slate-900">State parliaments</a> › {{ $parliament->title() }} › Debates</nav>
<div class="mt-3 flex flex-wrap items-center gap-4">
<img src="{{ $parliament->flagUrl() }}" alt="Flag of {{ $parliament->title() }}" width="96" height="48" class="h-12 w-24 flex-none border border-solid border-slate-300 object-cover">
<h2 class="!m-0 text-2xl font-extrabold leading-tight text-slate-900 md:text-3xl">{{ $title }}</h2>
</div>
</div>
<x-debates.week :week="$week" :houses="$houses" :only="$only" :url="fn (array $query): string => route('states.week', [$parliament->value, ...$query])" />
</x-states.card>
@endsection
