@extends('layout.legacy')

@section('content')
<x-states.card>
<div>
<h2 class="!m-0 text-2xl font-extrabold leading-tight text-slate-900 md:text-3xl">{{ $title }}</h2>
</div>
<x-debates.week :week="$week" :houses="$houses" :only="$only" :opened="$opened" :url="fn (array $query): string => route('hansard', $query)" />
</x-states.card>
@endsection
