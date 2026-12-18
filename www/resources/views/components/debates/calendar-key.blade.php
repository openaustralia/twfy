{{-- What the marks on a calendar of sitting days mean: a dot for each house that sat, and outlines for expected days. --}}
@props(['week', 'houses'])
<p aria-hidden="true" {{ $attributes->class('!m-0 flex flex-wrap items-center gap-x-5 gap-y-1 text-[13px] text-slate-600') }}>
@foreach ($houses as $house)
<span class="inline-flex items-center gap-1.5"><span class="block h-2 w-2 rounded-full {{ $house->upper ? 'bg-rose-400' : 'bg-teal-400' }}"></span>{{ $house->short }} sat</span>
@endforeach
@if ($week->expected->contains(true))
<span class="inline-flex items-center gap-1.5"><span class="block h-3.5 w-3.5 rounded border-2 border-dashed border-red-700"></span>Expected to sit, no debates loaded</span>
@endif
@if ($week->expected->contains(false))
<span class="inline-flex items-center gap-1.5"><span class="block h-3.5 w-3.5 rounded border-2 border-dashed border-slate-400"></span>Expected to sit</span>
@endif
</p>
