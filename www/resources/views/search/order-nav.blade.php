{{-- The search results' views: $current is "date", "relevance" or "person". --}}
<nav aria-label="Order" class="flex gap-1 rounded-md bg-slate-100 p-1 text-sm">
@foreach (['date' => ['Newest first', null], 'relevance' => ['Best match', 'r'], 'person' => ['Use by person', 'p']] as $value => [$label, $o])
@if ($current === $value)
<span aria-current="true" class="rounded bg-white px-3 py-1.5 font-semibold shadow">{{ $label }}</span>
@else
<a href="{{ request()->fullUrlWithQuery(['o' => $o, 'p' => null]) }}" class="rounded px-3 py-1.5 font-semibold !text-slate-900 !no-underline hover:bg-white/60">{{ $label }}</a>
@endif
@endforeach
</nav>
