@extends('layout.legacy')

@section('content')
@php
$pageUrl = fn (int $number): string => request()->fullUrlWithQuery(['p' => $number > 1 ? $number : null]);
$lastPage = $results ? max(1, (int) ceil($results->total / $perPage)) : 1;
$avatar = function (\OpenAustralia\TWFY\Models\Member $member, string $size): string {
    $box = $size === 'large' ? 'h-14 w-14 text-base' : 'h-10 w-10 text-sm';
    if ($member->avatar_url) {
        return '<img src="' . e($member->avatar_url) . '" alt="" class="' . $box . ' flex-none rounded-full bg-slate-200 object-cover object-top">';
    }
    return '<span aria-hidden="true" class="' . $box . ' inline-flex flex-none items-center justify-center rounded-full bg-slate-600 font-bold text-white">' . e($member->initials) . '</span>';
};
@endphp
<x-page>
<div class="space-y-6">
<x-card>
@include('search.form')
<details class="mt-4 text-sm leading-relaxed text-slate-600 [&_code]:rounded [&_code]:bg-slate-100 [&_code]:px-1 [&_code]:text-slate-800 [&_li]:!my-1 [&_li]:!text-sm [&_ul]:!m-0 [&_ul]:!list-disc [&_ul]:!pl-5">
<summary class="w-fit cursor-pointer text-sm font-semibold text-slate-700 hover:text-slate-900">Search tips</summary>
<div class="mt-2">
@include('help.search-tips-list')
</div>
</details>
</x-card>

<div class="flex flex-wrap items-start gap-6">


<div class="flex min-w-0 flex-[999_1_560px] flex-col gap-6">
<a href="#search-in" class="self-start text-sm font-semibold lg:hidden">Choose which parliaments to search</a>

@if ($person)
<x-card class="flex items-center gap-4 !p-5">
{!! $avatar($person, 'large') !!}
<div>
<p class="!m-0 text-sm text-slate-600">Speeches by</p>
<a href="{{ $person->profile_url }}" class="text-lg font-bold">{{ $person->full_name }}</a>
</div>
</x-card>
@endif

@if ($postcode)
<x-card class="!p-5">
<p class="!m-0">Looking for the Representative for {{ $postcode }}? <a href="/mp/?pc={{ urlencode($postcode) }}" class="font-semibold">Find your Representative</a>.</p>
</x-card>
@endif

@if ($people->isNotEmpty())
<x-card class="!p-5">
<h3 class="!mt-0 text-base font-bold text-slate-900">People matching ‘{{ $words }}’</h3>
@php($shown = 6)
<ul class="!m-0 grid list-none grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-3 !p-0">
@foreach ($people as $member)
@if ($loop->index === $shown)
</ul>
<details class="mt-3">
<summary class="cursor-pointer text-sm font-semibold text-teal-800">Show {{ $people->count() - $shown }} more {{ $people->count() - $shown === 1 ? 'person' : 'people' }}</summary>
<ul class="!mb-0 !mt-3 grid list-none grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-3 !p-0">
@endif
<li class="flex items-center gap-3 !m-0">
{!! $avatar($member, 'small') !!}
<div class="min-w-0">
<a href="{{ $member->profile_url }}" class="font-semibold">{{ $member->full_name }}</a>
@php($about = implode(', ', array_filter([$member->display_constituency, $member->party_name])))
<p class="!m-0 text-sm text-slate-600">{{ $member->isSitting() ? $about : ($about !== '' ? 'Formerly ' . $about : 'Former member') }}</p>
<a href="{{ route('search', ['pid' => $member->person_id, 'pop' => 1]) }}" class="text-sm">Their speeches</a>
</div>
</li>
@endforeach
</ul>
@if ($people->count() > $shown)
</details>
@endif
</x-card>
@endif

@if ($glossary->isNotEmpty())
<x-card class="!p-5">
<h3 class="!mt-0 text-base font-bold text-slate-900">In the glossary</h3>
<p class="!m-0">
@foreach ($glossary as $term)
<a href="/glossary/?gl={{ $term->glossary_id }}" class="font-semibold">{{ $term->title }}</a>@if (!$loop->last), @endif
@endforeach
</p>
</x-card>
@endif

@if ($results && count($results->byPeriod) > 1)
@include('search.use-over-time', ['byPeriod' => $results->byPeriod])
@endif

<x-card>
@if (!$available)
<p class="!m-0">Searching debates isn’t available on this copy of the site.</p>
@elseif ($results->total === 0)
<h3 class="!m-0 text-lg font-bold text-slate-900">No debates found</h3>
<p class="!mb-0 text-slate-700">Nothing matched {{ $description ?: 'your search' }}. Try fewer words, or search every parliament.</p>
@else
<div class="flex flex-wrap items-baseline justify-between gap-3 border-0 border-b border-solid border-slate-200 pb-4">
<h3 class="!m-0 text-lg font-bold text-slate-900">
{{ number_format(($pageNumber - 1) * $perPage + 1) }} to {{ number_format(min($pageNumber * $perPage, $results->total)) }} of {{ $results->total >= 500 ? 'about ' : '' }}{{ number_format($results->total) }} results
</h3>
<nav aria-label="Order" class="flex gap-1 rounded-md bg-slate-100 p-1 text-sm">
@foreach (['date' => 'Newest first', 'relevance' => 'Best match'] as $value => $label)
@if ($order === $value)
<span aria-current="true" class="rounded bg-white px-3 py-1.5 font-semibold shadow">{{ $label }}</span>
@else
<a href="{{ request()->fullUrlWithQuery(['o' => $value === 'relevance' ? 'r' : null, 'p' => null]) }}" class="rounded px-3 py-1.5 font-semibold !text-slate-900 !no-underline hover:bg-white/60">{{ $label }}</a>
@endif
@endforeach
<a href="{{ request()->fullUrlWithQuery(['o' => 'p', 'p' => null]) }}" class="rounded px-3 py-1.5 font-semibold !text-slate-900 !no-underline hover:bg-white/60">Use by person</a>
</nav>
</div>
<p class="!mb-0 !mt-3 text-sm text-slate-600">Items {{ $description }}</p>

<ol class="!m-0 list-none !p-0">
@foreach ($results->items as $result)
<li class="flex gap-4 border-0 border-b border-solid border-slate-200 py-5 last:border-b-0">
@if ($result['speaker'])
<a href="{{ $result['speaker']->profile_url }}" aria-hidden="true" tabindex="-1" class="!no-underline">{!! $avatar($result['speaker'], 'small') !!}</a>
@elseif ($result['heading'])
<span class="w-10 flex-none"></span>
@else
<span aria-hidden="true" class="inline-flex h-10 w-10 flex-none items-center justify-center rounded-full bg-slate-200 text-sm font-bold text-slate-500">?</span>
@endif
<div class="min-w-0 flex-1">
<p class="!m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-600">
@if ($result['parliament']['flag'])
<img src="{{ $result['parliament']['flag'] }}" alt="" width="40" height="20" class="h-5 w-10 flex-none rounded-sm ring-1 ring-slate-200">
@endif
<x-debates.house-icon :upper="$result['house']->upper" :lower="!$result['house']->upper" :size="14" class="{{ $result['house']->upper ? 'text-rose-600' : 'text-teal-600' }}" />
<span>{{ $result['parliament']['flag'] ? $result['parliament']['short'] . ' ' : '' }}{{ $result['house']->name }}</span>
<span aria-hidden="true">·</span>
<time datetime="{{ $result['date']->toDateString() }}">{{ $result['date']->format('j F Y') }}</time>
</p>
<h4 class="!mx-0 !mb-1 !mt-1 !p-0 text-base font-bold"><a href="{{ $result['url'] }}">{{ $result['title'] }}</a></h4>
@if ($result['speaker'])
<p class="!m-0 text-sm font-semibold text-slate-800">{{ $result['speaker']->full_name }}</p>
@elseif (!$result['heading'])
<p class="!m-0 text-sm font-semibold text-slate-600">Unknown speaker</p>
@endif
@if ($result['extract'] !== '')
<p class="!mb-0 !mt-1 text-[15px] leading-relaxed text-slate-700 [&_.hi]:bg-amber-100 [&_.hi]:font-semibold">{!! $result['extract'] !!}</p>
@endif
</div>
</li>
@endforeach
</ol>

@if ($lastPage > 1)
<nav aria-label="Pages of results" class="flex flex-wrap items-center justify-between gap-3 border-0 border-t border-solid border-slate-200 pt-4">
@if ($pageNumber > 1)
<a href="{{ $pageUrl($pageNumber - 1) }}" rel="prev" class="inline-flex min-h-11 items-center rounded border border-solid border-slate-300 px-4 font-semibold !text-slate-900 !no-underline hover:bg-slate-50">Previous</a>
@else
<span></span>
@endif
<span class="text-sm text-slate-600">Page {{ $pageNumber }} of {{ $results->total >= 500 ? 'about ' : '' }}{{ number_format($lastPage) }}</span>
@if ($pageNumber < $lastPage)
<a href="{{ $pageUrl($pageNumber + 1) }}" rel="next" class="inline-flex min-h-11 items-center rounded border border-solid border-slate-300 px-4 font-semibold !text-slate-900 !no-underline hover:bg-slate-50">Next</a>
@else
<span></span>
@endif
</nav>
@endif
@endif
</x-card>

</div>

<aside id="search-in" class="flex min-w-0 flex-[1_1_260px] scroll-mt-4 flex-col gap-6 lg:order-first">
<x-card class="!p-5">
<form action="{{ route('search') }}" method="get" class="flex flex-col gap-4">
<input type="hidden" name="s" value="{{ $words }}">
@if ($person)
<input type="hidden" name="pid" value="{{ $person->person_id }}">
@endif
@if ($order === 'relevance')
<input type="hidden" name="o" value="r">
@endif
@foreach ($filters as $name => $value)
<input type="hidden" name="{{ $name }}" value="{{ $value }}">
@endforeach
<fieldset class="!m-0 flex flex-col gap-3 border-0 !p-0">
<legend class="mb-1 text-base font-bold text-slate-900">Search in</legend>
<p class="!m-0 text-sm text-slate-600">{{ $chosen === [] ? 'Every parliament. Tick some to narrow the search.' : 'Only the ones ticked.' }}</p>
@foreach ($choices->parliaments as $parliament)
<div class="flex flex-col gap-1">
<label class="flex min-h-9 cursor-pointer items-center gap-2 font-semibold text-slate-900">
<input type="checkbox" name="in[]" value="{{ $parliament['key'] }}" @checked(in_array($parliament['key'], $chosen, true)) class="h-4 w-4">
@if ($parliament['flag'])
<img src="{{ $parliament['flag'] }}" alt="" width="48" height="24" class="h-6 w-12 flex-none rounded-sm ring-1 ring-slate-200">
@endif
{{ $parliament['name'] }}
</label>
@foreach ($parliament['houses'] as $house)
<label class="ml-6 flex min-h-9 cursor-pointer items-center gap-2 text-sm text-slate-700">
<input type="checkbox" name="in[]" value="{{ $house['key'] }}" @checked(in_array($house['key'], $chosen, true)) class="h-4 w-4">
<x-debates.house-icon :upper="$house['house']->upper" :lower="!$house['house']->upper" :size="16" class="{{ $house['house']->upper ? 'text-rose-600' : 'text-teal-600' }}" />{{ $house['house']->name }}
</label>
@endforeach
</div>
@endforeach
</fieldset>
<div class="flex flex-wrap items-center gap-3">
<button type="submit" class="min-h-11 cursor-pointer rounded border-0 bg-teal-700 px-4 font-semibold text-white hover:bg-teal-800">Update results</button>
@if ($chosen !== [])
<a href="{{ request()->fullUrlWithQuery(['in' => null, 'p' => null]) }}" class="text-sm font-semibold">Search everywhere</a>
@endif
</div>
</form>
</x-card>

@if ($description)
<x-card class="!p-5">
<h3 class="!m-0 text-base font-bold text-slate-900">Hear about new results</h3>
<ul class="!mb-0 !mt-3 flex list-none flex-col gap-2 !p-0 text-sm [&>li]:!m-0">
<li><a href="/alert/?only=1{{ $words !== '' ? '&keyword=' . urlencode($words) : '' }}{{ $person ? '&pid=' . $person->person_id : '' }}">Get an email alert</a> for items {{ $description }}</li>
<li><a href="/search/rss/?s={{ urlencode($feedQuery) }}" class="inline-flex items-center gap-1.5 align-middle"><x-rss-icon :size="16" />Get an RSS feed</a> of federal results (<a href="{{ WEBPATH }}help/#rss" title="An explanation of what RSS feeds are for">?</a>)</li>
@if ($words !== '')
<li><a href="/search/?s={{ urlencode($words) }}&amp;o=p">Who says this the most?</a></li>
@endif
</ul>
</x-card>
@endif
</aside>
</div>
</div>
</x-page>
@endsection
