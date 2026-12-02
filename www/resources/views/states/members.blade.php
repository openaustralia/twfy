@extends('members.list', [
    'route' => 'states.nsw.members',
    'routeParameters' => ['chamber' => $house->slug()],
    'heading' => 'All New South Wales members',
    'lead' => 'Every member of the New South Wales ' . $house->title() . '.',
    'area' => 'Electorate',
    'withProfiles' => false,
    'withDonate' => false,
])

@section('finder')
<nav aria-label="More about this house" class="flex gap-5 text-base font-semibold">
<a href="{{ route('states.nsw.debates', $house->slug()) }}" class="!text-white !underline">Debates</a>
<a href="{{ route('states.index') }}" class="!text-white !underline">State parliaments</a>
</nav>
@endsection
