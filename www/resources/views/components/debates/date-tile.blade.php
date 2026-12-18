{{-- A day as a small calendar page: the month above the day of the month. --}}
@props(['date', 'quiet' => false])
<span aria-hidden="true" {{ $attributes->class(['inline-flex w-[34px] flex-none flex-col overflow-hidden rounded border border-slate-400 text-center leading-none', 'border-dashed' => $quiet, 'border-solid bg-white' => !$quiet]) }}>
<span class="block py-0.5 text-[9px] font-bold tracking-[0.06em] {{ $quiet ? 'bg-slate-200 text-slate-600' : 'bg-[#26343b] text-white' }}">{{ strtoupper($date->format('M')) }}</span>
<span class="block pb-1 pt-[3px] text-base {{ $quiet ? 'font-bold text-slate-600' : 'font-extrabold text-slate-900' }}">{{ $date->format('j') }}</span>
</span>
