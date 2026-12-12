<section aria-labelledby="page-h" class="mb-8 flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-lg {{ $theme->hero }} p-5 !text-white shadow-md md:p-8">
@if ($house instanceof \OpenAustralia\TWFY\Parliament\StateChamber)
<img class="h-20 w-40 flex-none rounded-md shadow-lg ring-1 ring-white/40 md:h-28 md:w-56" src="{{ $house->state()->flagUrl() }}" alt="Flag of {{ $house->state()->title() }}" width="224" height="112">
@endif
<div class="min-w-0 flex-[1_1_360px]">
<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
<span class="inline-block rounded-full {{ $theme->chip }} px-3 py-0.5 text-xs font-bold uppercase tracking-[0.08em] !text-white">{{ $house->title() }}</span>
@if ($house instanceof \OpenAustralia\TWFY\Parliament\StateChamber)
<x-states.house-level class="!text-slate-300" :upper="$house->isUpperHouse()" />
@endif
</div>
<h1 id="page-h" class="!m-0 !mt-2 !block !p-0 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight !text-white">{{ $heading }}</h1>
<p class="!m-0 !mt-2 text-[17px] {{ $theme->label }}">{{ $lead }}</p>
</div>
@yield('finder')
</section>
