{{-- A small line chart of how many items a search matches each four months, with yearly totals in a table for screen readers. --}}
@php
$names = ['1' => 'January to April', '2' => 'May to August', '3' => 'September to December'];
$label = fn (string $period): string => $names[substr($period, 5)] . ' ' . substr($period, 0, 4);
$most = max($byPeriod);
$count = count($byPeriod);
$height = 40;
$y = fn (int $items): float => round($height - $items / $most * $height, 2);
$points = collect(array_values($byPeriod))->map(fn (int $items, int $i): string => ($i + 0.5) . ',' . $y($items))->implode(' ');
$byYear = collect($byPeriod)->groupBy(fn (int $items, string $period): string => substr($period, 0, 4), true)->map->sum();
$current = date('Y') . '-' . (intdiv((int) date('n') - 1, 4) + 1);
@endphp
<x-card class="!p-5">
<div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
<h3 class="!m-0 !p-0 text-base font-bold text-slate-900">Use over time</h3>
<p class="!m-0 text-sm text-slate-600">Most in {{ $label(array_search($most, $byPeriod, true)) }}, with {{ number_format($most) }} {{ $most === 1 ? 'item' : 'items' }}</p>
</div>
<svg aria-hidden="true" focusable="false" class="mt-3 block h-10 w-full overflow-visible" viewBox="0 0 {{ $count }} {{ $height }}" preserveAspectRatio="none">
<line x1="0" y1="{{ $height }}" x2="{{ $count }}" y2="{{ $height }}" class="stroke-slate-300" stroke-width="1" vector-effect="non-scaling-stroke" />
<polyline points="{{ $points }}" fill="none" class="stroke-teal-600" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
@foreach ($byPeriod as $period => $items)
<g class="group">
<title>{{ $label($period) }}{{ $period === $current ? ' so far' : '' }}: {{ number_format($items) }} {{ $items === 1 ? 'item' : 'items' }}</title>
<rect x="{{ $loop->index }}" y="0" width="1" height="{{ $height }}" fill="transparent" />
<line x1="{{ $loop->index + 0.5 }}" y1="0" x2="{{ $loop->index + 0.5 }}" y2="{{ $height }}" class="stroke-slate-500 opacity-0 group-hover:opacity-100" stroke-width="1" vector-effect="non-scaling-stroke" />
</g>
@endforeach
</svg>
<div aria-hidden="true" class="mt-1 flex justify-between text-xs text-slate-500">
<span>{{ substr(array_key_first($byPeriod), 0, 4) }}</span>
<span>{{ substr(array_key_last($byPeriod), 0, 4) }}</span>
</div>
<table class="sr-only">
<caption>Items {{ $description }}, by year</caption>
<thead><tr><th scope="col">Year</th><th scope="col">Items</th></tr></thead>
<tbody>
@foreach ($byYear as $year => $items)
<tr><th scope="row">{{ $year }}</th><td>{{ number_format($items) }}</td></tr>
@endforeach
</tbody>
</table>
</x-card>
