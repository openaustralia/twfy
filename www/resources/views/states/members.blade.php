@extends('members.list', [
    'route' => 'states.members',
    'routeParameters' => ['parliament' => $house->state()->value, 'chamber' => $house->slug()],
    'heading' => 'All ' . $house->state()->title() . ' members',
    'lead' => 'Every member of the ' . $house->title() . '.',
    'area' => 'Electorate',
    'withPositions' => false,
    'withDonate' => false,
])

@section('finder')
<nav aria-label="More about this house" class="flex gap-5 text-base font-semibold">
<a href="{{ route('states.debates', [$house->state()->value, $house->slug()]) }}" class="!text-white !underline">Debates</a>
<a href="{{ route('states.index') }}" class="!text-white !underline">State parliaments</a>
</nav>
@endsection
