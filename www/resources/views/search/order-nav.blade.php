{{-- The search results' views: $current is "date", "relevance" or "person". --}}
<nav aria-label="Order" class="flex gap-1 rounded-md bg-slate-100 p-1 text-sm">
@foreach (['date' => 'Newest first', 'relevance' => 'Best match', 'person' => 'Use by person'] as $value => $label)
@if ($current === $value)
<span aria-current="true" class="rounded bg-white px-3 py-1.5 font-semibold shadow">{{ $label }}</span>
@else
<a href="{{ request()->fullUrlWithQuery(['o' => \OpenAustralia\TWFY\Http\Requests\SearchRequest::ORDERS[$value], 'p' => null]) }}" class="rounded px-3 py-1.5 font-semibold !text-slate-900 !no-underline hover:bg-white/60">{{ $label }}</a>
@endif
@endforeach
</nav>
