<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Email alerts per day', null]]" />
<x-admin.filters :choices="$filters" />
<x-admin.note class="max-w-3xl">Days are Sydney time, from {{ $from }} to {{ $to }}. Someone is a new subscriber when they confirm an alert and have no others, and an unsubscriber when they remove their last one. Counting began when this report was added, so earlier days are not shown.</x-admin.note>

<x-admin.heading>Email alerts per day</x-admin.heading>
<x-admin.table :headings="['Day', 'Emails sent', 'New alerts', 'Deleted alerts', 'New subscribers', 'Unsubscribers']" :numeric="[1, 2, 3, 4, 5]" empty="Nothing counted for this period.">
@foreach ($days as $day)
<x-admin.row>
<x-admin.cell class="whitespace-nowrap">{{ $day->date->toDateString() }}</x-admin.cell>
@foreach ($counts as $count)
<x-admin.cell numeric>{{ number_format($day->$count) }}</x-admin.cell>
@endforeach
</x-admin.row>
@endforeach
@if ($days->count() > 1)
<x-admin.row class="font-semibold">
<x-admin.cell>Total</x-admin.cell>
@foreach ($counts as $count)
<x-admin.cell numeric>{{ number_format($days->sum($count)) }}</x-admin.cell>
@endforeach
</x-admin.row>
@endif
</x-admin.table>
