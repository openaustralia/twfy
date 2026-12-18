@extends('layout.legacy')

@section('content')
<x-states.card>
<x-states.header :state="$parliament" :trail="[['Debates', null]]" :title="$week ? 'Debates for the week of ' . $week->start->format('j F Y') : 'Debates'" :lead="'In the ' . implode(' and the ', array_map(fn ($house): string => $house->name, $shown)) . '.'">
<x-slot:aside>
<nav aria-label="More about this parliament" class="flex flex-wrap gap-x-5 gap-y-2 text-base font-semibold lg:flex-col lg:items-start">
@foreach ($parliament->chambers() as $chamber)
<a href="{{ route('states.members', [$parliament->value, $chamber->slug()]) }}" class="inline-flex items-center gap-1.5 !text-white !underline">
{{-- A person. --}}
<x-icon path="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z" />
{{ ucfirst((string) last(explode(' ', $chamber->apiName()))) }} members</a>
@endforeach
<a href="{{ route('states.index') }}" class="!text-white !underline">State parliaments</a>
</nav>
</x-slot:aside>
</x-states.header>
<x-debates.week :week="$week" :houses="$houses" :only="$only" :opened="$opened" :url="fn (array $query): string => route('states.week', [$parliament->value, ...$query])" />
</x-states.card>
@endsection
