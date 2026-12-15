{{-- What the page is, $about, and what debates are for, then the month of the page's day, with each sitting day of its house linking to its day page, and arrows to the months either side in the year of sitting days. --}}
@php
$monthUrl = fn ($month): string => route('hansard', ['house' => $house->hansardKey(), 'year' => $month->year], false) . '#' . $month->format('F');
$month = collect($week->months)->first(fn ($month): bool => $month->isSameMonth($date)) ?? $week->months[1];
$arrow = fn (string $path): string => '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="block"><path d="' . $path . '"></path></svg>';
@endphp
<aside aria-label="About this page" class="mt-10 space-y-6 lg:mt-0">
<section aria-labelledby="what-is-this" class="rounded-lg border border-solid border-slate-200 bg-white p-4 shadow-sm">
<h3 id="what-is-this" class="!m-0 text-base font-bold text-slate-900">What is this?</h3>
<p class="!m-0 !mt-2 text-[15px] leading-relaxed text-slate-700">{{ $about }}</p>
@if ($house === \OpenAustralia\TWFY\Enums\House::Senate)
<p class="!m-0 !mt-3 text-[15px] leading-relaxed text-slate-700"><strong>Debates</strong> in the Senate are an opportunity for Senators from all parties to <strong>scrutinise</strong> government legislation and <strong>raise important local, national or topical issues</strong>.</p>
@else
<p class="!m-0 !mt-3 text-[15px] leading-relaxed text-slate-700"><strong>Debates</strong> in the House of Representatives are an opportunity for members from all parties to <strong>scrutinise</strong> government legislation and <strong>raise important local, national or topical issues</strong>.</p>
@endif
<p class="!m-0 !mt-3 text-[15px] leading-relaxed text-slate-700">And sometimes to shout at each other.</p>
</section>
<section aria-labelledby="sitting-days">
<div class="rounded-lg border border-solid border-slate-200 bg-white p-4 shadow-sm">
<div class="mb-3 flex items-center justify-between gap-2">
@if ($week->previousMonth)
<a href="{{ $monthUrl($week->previousMonth) }}" class="flex h-9 w-9 items-center justify-center rounded border border-solid border-slate-300 !text-slate-900 hover:bg-slate-50" aria-label="Previous month, {{ $week->previousMonth->format('F Y') }}">{!! $arrow('M15 6l-6 6 6 6') !!}</a>
@else
<span class="w-9"></span>
@endif
<h3 id="sitting-days" class="!m-0 text-base font-bold text-slate-900">Sitting days</h3>
@if ($week->nextMonth)
<a href="{{ $monthUrl($week->nextMonth) }}" class="flex h-9 w-9 items-center justify-center rounded border border-solid border-slate-300 !text-slate-900 hover:bg-slate-50" aria-label="Next month, {{ $week->nextMonth->format('F Y') }}">{!! $arrow('M9 6l6 6-6 6') !!}</a>
@else
<span class="w-9"></span>
@endif
</div>
<x-debates.month :month="$month" :week="$week" :link="fn ($day, $sat): string => $sat->dayUrl($day)" :current="fn ($day): bool => $day->isSameDay($date)" />
<x-debates.calendar-key class="!mt-3" :week="$week" :houses="[$debatesHouse]" />
</div>
</section>
</aside>
