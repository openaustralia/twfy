{{-- Where a State parliaments page sits: the parliaments, the state's house (or the state, on a page for both), then the page's own trail, each a [label, url] pair. The last is this page. --}}
@props(['chamber' => null, 'state' => null, 'trail' => []])
@php
$state ??= $chamber->state();
$crumbs = [
    ['State parliaments', route('states.index', [], false)],
    [$chamber ? $state->abbreviation() . ' ' . $chamber->apiName() : $state->title(), route('states.index', [], false) . '#' . $state->value],
    ...$trail,
];
@endphp
<nav aria-label="Breadcrumb" {{ $attributes->class('text-sm') }}>
<ol class="!m-0 flex list-none flex-wrap items-center gap-x-2 gap-y-1 !p-0 text-slate-600">
@foreach ($crumbs as [$label, $url])
<li class="!m-0 flex items-center gap-x-2">
@if (!$loop->first)
<span aria-hidden="true" class="text-slate-400">&rsaquo;</span>
@endif
@if ($loop->last)
<span aria-current="page" class="font-semibold text-slate-900">{{ $label }}</span>
@elseif ($url)
<a href="{{ $url }}" class="!text-teal-700 !underline hover:!no-underline">{{ $label }}</a>
@else
<span>{{ $label }}</span>
@endif
</li>
@endforeach
</ol>
</nav>
