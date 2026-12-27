<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Photo status', null]]" />
<x-admin.note class="max-w-3xl">The sitting Representatives, by the photos in images/mps (small) and images/mpsL (large).</x-admin.note>

@foreach (['none' => 'No photo', 'small' => 'Only a small photo', 'both' => 'Large and small photos'] as $group => $heading)
<x-admin.heading>{{ $heading }} ({{ count($groups[$group]) }})</x-admin.heading>
<x-admin.table :headings="['Name', 'Party', 'Electorate']" empty="Nobody.">
@foreach ($groups[$group] as $member)
<x-admin.row>
<x-admin.cell>{{ $member['name'] }}</x-admin.cell>
<x-admin.cell>{{ $member['party'] }}</x-admin.cell>
<x-admin.cell>{{ $member['electorate'] }}</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>
@endforeach
