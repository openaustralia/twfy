@extends('members.list', [
    'route' => 'states.members',
    'routeParameters' => ['parliament' => $house->state()->value, 'chamber' => $house->slug()],
    'heading' => 'All ' . $house->state()->title() . ' members',
    'lead' => 'Every member of the ' . $house->title() . '.',
    'area' => 'Electorate',
    'withPositions' => false,
    'withDonate' => false,
])

@section('breadcrumbs')
<x-states.breadcrumbs class="mb-3" :chamber="$house" :trail="[['Members', null]]" />
@endsection

@section('finder')
<nav aria-label="More about this house" class="flex gap-5 text-base font-semibold">
@if ($house->state()->hasDebates())
<a href="{{ route('hansard', ['state' => $house->state()->value, 'house' => $house->slug()]) }}" class="inline-flex items-center gap-1.5 !text-white !underline">
{{-- A speech bubble. --}}
<x-icon path="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
Debates</a>
@endif
<a href="{{ route('states.index') }}" class="!text-white !underline">State and territory parliaments</a>
</nav>
@endsection

@section('sidebar')
@if ($house->state()->value === 'nt')
<x-states.ask-for-profiles />
@endif
@endsection
