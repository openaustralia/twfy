<x-admin.heading>Statistics</x-admin.heading>
<x-admin.table :headings="['Stat', 'Number']" :numeric="[1]">
@foreach ($totals as [$label, $count])
<x-admin.row>
<x-admin.cell>{{ $label }}</x-admin.cell>
<x-admin.cell numeric>{{ $count }}</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>

<div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
<span class="font-semibold text-slate-500">Email domain</span>
<x-admin.filters :choices="$domain_filters" />
</div>

@foreach ($lists as $title => $rows)
<x-admin.heading>{{ $title }}</x-admin.heading>
<x-admin.table :headings="[['label' => 'Email', 'href' => $email_sort_url], 'Email domain', 'Criteria', ['label' => 'Created', 'href' => $created_sort_url]]" empty="There are none.">
@foreach ($rows as $alert)
<x-admin.row>
<x-admin.cell>
@if ($alert['url'])
<x-admin.link :href="$alert['url']">{{ $alert['who'] }}</x-admin.link>
@else
{{ $alert['who'] }}
@endif
</x-admin.cell>
<x-admin.cell>{{ $alert['domain'] }}</x-admin.cell>
<x-admin.cell>{{ $alert['description'] }}</x-admin.cell>
<x-admin.cell>{{ $alert['created'] }}</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>
@endforeach
