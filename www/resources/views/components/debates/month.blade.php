{{-- One month of a calendar of sitting days, $week being the week or year whose days it marks. Each day links to its week through $query, or to each house's day page through $link when given, a day both houses sat offering each in a menu. $current says which days to mark as the ones the page shows. --}}
@props(['month', 'week', 'current', 'query' => null, 'link' => null])
@php
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
@endphp
<table {{ $attributes->class('!m-0 w-full border-collapse text-center text-sm') }}>
<caption class="pb-2 text-left text-[15px] font-bold text-slate-900">{{ $month->format('F Y') }}</caption>
<thead>
<tr>
@foreach ($days as $name)
<th scope="col" class="!bg-transparent !p-0 pb-1 text-xs font-semibold text-slate-500"><abbr title="{{ $name }}" class="no-underline">{{ substr($name, 0, 1) }}</abbr></th>
@endforeach
</tr>
</thead>
<tbody>
@for ($monday = $month->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY); $monday->lte($month->copy()->endOfMonth()); $monday->addWeek())
<tr>
@for ($offset = 0; $offset < 7; $offset++)
@php
$date = $monday->copy()->addDays($offset);
$sat = $week->calendar->get($date->toDateString(), []);
$shown = $current($date);
@endphp
<td class="!p-0.5">
@if (!$date->isSameMonth($month))
@elseif ($sat !== [] && $link && count($sat) > 1)
<details name="sitting-day" class="group relative">
<summary aria-label="{{ $date->format('l j F Y') }}: both houses sat" @if ($shown) aria-current="date" @endif class="flex h-9 cursor-pointer list-none flex-col items-center justify-center rounded font-bold [&::-webkit-details-marker]:hidden {{ $shown ? 'bg-[#26343b] text-white' : 'bg-slate-100 text-slate-900 hover:bg-slate-200' }}">
{{ $date->format('j') }}
<span aria-hidden="true" class="flex gap-0.5">
@foreach ($sat as $house)
<span class="block h-1.5 w-1.5 rounded-full {{ $house->upper ? 'bg-rose-400' : 'bg-teal-400' }}"></span>
@endforeach
</span>
</summary>
<ul class="absolute top-full z-10 !m-0 mt-1 w-max list-none rounded-md border border-slate-200 bg-white !p-1 text-left shadow-lg {{ $offset >= 4 ? 'right-0' : 'left-0' }}">
@foreach ($sat as $house)
<li class="!m-0"><a href="{{ $link($date, $house) }}" class="flex items-center gap-2 rounded px-3 py-2 !text-slate-900 !no-underline hover:bg-slate-100"><x-debates.house-icon :upper="$house->upper" :lower="!$house->upper" class="{{ $house->upper ? 'text-rose-600' : 'text-teal-600' }}" />{{ $house->name }}, {{ $date->format('j F') }}</a></li>
@endforeach
</ul>
</details>
@elseif ($sat !== [])
<a href="{{ $link ? $link($date, $sat[0]) : $query(['week' => $date->toDateString()]) }}" @if ($shown) aria-current="date" @endif title="{{ implode(' and ', array_map(fn ($house): string => $house->name, $sat)) }}" aria-label="{{ $date->format('l j F Y') }}: {{ implode(' and ', array_map(fn ($house): string => $house->short, $sat)) }} sat" class="flex h-9 flex-col items-center justify-center rounded font-bold !no-underline {{ $shown ? 'bg-[#26343b] !text-white' : 'bg-slate-100 !text-slate-900 hover:bg-slate-200' }}">
{{ $date->format('j') }}
<span aria-hidden="true" class="flex gap-0.5">
@foreach ($sat as $house)
<span class="block h-1.5 w-1.5 rounded-full {{ $house->upper ? 'bg-rose-400' : 'bg-teal-400' }}"></span>
@endforeach
</span>
</a>
@elseif ($week->expected->has($date->toDateString()))
@php($missing = $week->expected[$date->toDateString()])
<span title="{{ $missing ? 'Expected to sit, but no debates are loaded' : 'Expected to sit' }}" class="box-border flex h-9 flex-col items-center justify-center rounded border-2 border-dashed {{ $missing ? 'border-red-700 font-bold text-red-800' : 'border-slate-400 text-slate-600' }} {{ $shown ? 'bg-slate-200' : '' }}">{{ $date->format('j') }}<span class="sr-only">{{ $missing ? ': expected to sit, but no debates are loaded' : ': expected to sit' }}</span></span>
@else
<span class="flex h-9 items-center justify-center rounded {{ $shown ? 'bg-slate-200 text-slate-700' : 'text-slate-400' }}">{{ $date->format('j') }}</span>
@endif
</td>
@endfor
</tr>
@endfor
</tbody>
</table>
