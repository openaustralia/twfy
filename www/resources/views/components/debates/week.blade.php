{{-- A week of a parliament's debates: each day with the houses that sat and who spoke, opening to each house's proceedings. The day asked for, $opened, starts open. --}}
@props(['week', 'houses', 'only', 'url', 'opened' => null])
@php
$two = count($houses) > 1;
$colours = fn ($house): array => $house->upper
  ? ['pill' => 'bg-rose-100 !text-rose-900', 'rule' => 'border-rose-800', 'icon' => '!text-rose-800', 'link' => '!text-rose-900']
  : ['pill' => 'bg-teal-100 !text-teal-800', 'rule' => 'border-teal-700', 'icon' => '!text-teal-700', 'link' => '!text-teal-700'];
$query = fn (array $change): string => $url(array_filter($change + ['house' => $only?->key]));
$sitting = $week ? $week->days->filter(fn (array $day): bool => $day['houses'] !== []) : collect();
@endphp
<div>
@if ($week)
<x-debates.calendar :week="$week" :query="$query" :houses="$only ? [$only] : $houses" />
@endif
<div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-0 border-b-2 border-solid border-slate-200 pb-3">
@if ($two)
<nav aria-label="Show houses" class="flex flex-wrap gap-1 rounded-md bg-slate-100 p-1">
@foreach ([null, ...$houses] as $choice)
@php($current = $choice?->key === $only?->key)
<a href="{{ $url(array_filter(['house' => $choice?->key, 'week' => $week?->start->toDateString()])) }}" @if ($current) aria-current="page" @endif class="inline-flex min-h-10 items-center gap-2 rounded px-3.5 text-[15px] font-semibold !text-slate-900 !no-underline {{ $current ? 'bg-white shadow' : 'hover:bg-white/60' }}">
<x-debates.house-icon :upper="!$choice || $choice->upper" :lower="!$choice || !$choice->upper" />{{ $choice?->short ?? 'Both Federal houses' }}
</a>
@endforeach
</nav>
@endif
@if ($week && $week->years->count() > 1)
<div class="flex items-center gap-2">
<span aria-hidden="true" class="text-sm font-semibold text-slate-700">Jump to year</span>
<details class="relative">
<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded border border-solid border-slate-300 px-3.5 font-semibold [&::-webkit-details-marker]:hidden"><span class="sr-only">Jump to year, showing </span>{{ $week->start->year }} <span aria-hidden="true">▾</span></summary>
<ul class="absolute right-0 z-10 !m-0 !mt-1 max-h-72 list-none overflow-y-auto rounded border border-solid border-slate-300 bg-white !p-1 shadow-lg">
@foreach ($week->years as $year => $latest)
<li class="!m-0"><a href="{{ $query(['week' => $latest->toDateString()]) }}" class="block rounded px-4 py-2 font-semibold !text-slate-900 !no-underline hover:bg-slate-100">{{ $year }}</a></li>
@endforeach
</ul>
</details>
</div>
@endif
</div>

@if ($week === null)
<p class="mt-6 text-base text-slate-800">No debates have been loaded yet.</p>
@else
<x-debates.week-nav :week="$week" :days="$sitting->count()" :query="$query" label="Sitting weeks" class="border-0 border-b border-solid border-slate-200" />
<ol class="!m-0 list-none !p-0">
@foreach ($week->days as $day)
@if ($day['houses'] !== [])
<li class="!m-0 border-0 border-b border-solid border-slate-200 py-4">
<details class="group" @if ($opened && $day['date']->isSameDay($opened)) open @endif>
<summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-6 gap-y-3 [&::-webkit-details-marker]:hidden">
<span class="min-w-0 flex-[1_1_260px]">
<span class="-ml-1 inline-flex min-h-11 items-center gap-1.5 rounded-md border border-solid border-slate-300 bg-white py-0 pl-1 pr-3 text-[19px] font-bold text-slate-900 group-open:bg-slate-100">
<svg aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="block flex-none transition-transform group-open:rotate-90"><path d="M9 6l6 6-6 6"></path></svg>
<x-debates.date-tile class="my-1 mr-1" :date="$day['date']" />
{{ $day['date']->format('l j F Y') }}
<span class="ml-1 text-[13px] font-semibold text-slate-600"><span class="group-open:hidden">Show debates</span><span class="hidden group-open:inline">Hide debates</span></span>
</span>
<span class="mt-1 flex flex-wrap items-center gap-1.5">
@if ($two)
@foreach ($day['houses'] as $sat)
<span class="inline-flex items-center gap-1 rounded-full py-0.5 pl-1.5 pr-2 text-xs font-bold {{ $colours($sat['house'])['pill'] }}"><x-debates.house-icon :upper="$sat['house']->upper" :lower="!$sat['house']->upper" :size="14" />{{ $sat['house']->short }} · {{ $sat['house']->upper ? 'upper' : 'lower' }} house</span>
@endforeach
@endif
<span class="text-sm text-slate-600">{{ count($day['people']) }} {{ count($day['people']) === 1 ? 'member' : 'members' }} spoke · {{ number_format($day['speeches']) }} {{ \Illuminate\Support\Str::plural('speech', $day['speeches']) }}</span>
</span>
</span>
<x-debates.faces :people="$day['people']" :max="8" :label="count($day['people']) . ' members spoke this day'" />
</summary>
<div class="mt-4 grid grid-cols-[repeat(auto-fit,minmax(300px,1fr))] gap-5">
@foreach ($day['houses'] as $sat)
<section>
<h3 class="!m-0 flex items-center gap-2 border-0 border-b-[3px] border-solid pb-1.5 text-base font-bold text-slate-900 {{ $colours($sat['house'])['rule'] }}"><span class="inline-flex {{ $colours($sat['house'])['icon'] }}"><x-debates.house-icon :upper="$sat['house']->upper" :lower="!$sat['house']->upper" :size="20" /></span><a href="{{ $sat['url'] }}" class="!text-slate-900 !no-underline hover:!underline">{{ $sat['house']->name }}@if ($two) ({{ $sat['house']->upper ? 'upper' : 'lower' }} house)@endif</a></h3>
<ul class="!m-0 list-none !p-0">
@foreach ($sat['proceedings'] as $proceeding)
<li class="!m-0 border-0 border-b border-solid border-slate-100 py-2.5">
<div class="flex items-center justify-between gap-3">
<a href="{{ $proceeding['url'] }}" class="text-base font-bold !text-slate-900 underline hover:!text-slate-700">{{ $proceeding['title'] }}</a>
@if ($proceeding['people'] !== [])
<x-debates.faces size="small" :people="$proceeding['people']" :max="4" :label="count($proceeding['people']) . ' ' . (count($proceeding['people']) === 1 ? 'member' : 'members') . ' spoke'" />
@endif
</div>
@if ($proceeding['topics'] !== [])
<ul class="!m-0 !mt-1 !ml-6 list-none !p-0">
@foreach ($proceeding['topics'] as $topic)
<li class="!m-0 py-1"><a href="{{ $topic['url'] }}" class="text-[15px] {{ $colours($sat['house'])['link'] }} underline hover:no-underline">{{ $topic['title'] }}</a></li>
@endforeach
</ul>
@endif
</li>
@endforeach
</ul>
</section>
@endforeach
</div>
</details>
</li>
@elseif (!$day['date']->isWeekend() || $day['sat'] !== [])
<li class="!m-0 flex flex-wrap items-center gap-2.5 border-0 border-b border-solid border-slate-200 py-2 text-slate-600">
<x-debates.date-tile class="ml-[31px]" :date="$day['date']" quiet />
<span class="text-base font-semibold text-slate-700">{{ $day['date']->format('l j F Y') }}</span>
<span class="text-sm">{{ $day['sat'] !== [] ? $only->short . ' did not sit' : 'No sitting' }}</span>
</li>
@endif
@endforeach
</ol>
<x-debates.week-nav :week="$week" :days="$sitting->count()" :query="$query" label="Sitting weeks (bottom)" class="mt-2" />
@endif
</div>
