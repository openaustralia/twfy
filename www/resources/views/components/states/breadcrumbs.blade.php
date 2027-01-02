{{-- Where a State parliaments page sits: the parliaments, the state's house (or the state, on a page for both), then the page's own trail, each a [label, url] pair. The last is this page. --}}
@props(['chamber' => null, 'state' => null, 'trail' => []])
@php
$state ??= $chamber->state();
$crumbs = [
    ['State and territory parliaments', route('states.index', [], false)],
    [$chamber ? $state->abbreviation() . ' ' . $chamber->apiName() : $state->title(), route('states.index', [], false) . '#' . $state->value],
    ...$trail,
];
@endphp
<x-debates.breadcrumbs {{ $attributes }} :crumbs="$crumbs" />
