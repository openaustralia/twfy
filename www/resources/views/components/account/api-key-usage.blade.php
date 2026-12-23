{{-- A key's calls in the last day, week and month, and in all. --}}
@props(['usage'])
<dl {{ $attributes->merge(['class' => '!m-0 grid grid-cols-2 gap-3 sm:grid-cols-4']) }}>
@foreach (['day' => 'Last 24 hours', 'week' => 'Last week', 'month' => 'Last month', 'total' => 'All time'] as $period => $label)
<div class="rounded-lg bg-slate-50 px-3 py-2.5">
<dt class="text-sm text-slate-600">{{ $label }}</dt>
<dd class="!m-0 mt-0.5 text-xl font-bold tabular-nums text-slate-900">{{ number_format($usage[$period]) }}</dd>
</div>
@endforeach
</dl>
