@extends('layout.legacy')
@use('OpenAustralia\TWFY\Enums\HansardType')

@section('content')
<x-states.card>
@php
$trail = [[$section['title'], $section['url']], [$title, $single ? $topicUrl : null]];
if ($single) {
    $trail[] = [$items->first()->speaker?->full_name ?? 'Procedure', null];
}
$speeches = $items->where('htype', HansardType::Speech->value)->count();
$lastTime = null;
@endphp
<x-debates.header :house="$house" :date="$date" :trail="$trail" :title="$title" :about="'This is a transcript of what was said in the ' . $house->title() . ' on ' . $date->format('l j F Y') . ', in the section called ' . $section['title'] . '.'" :lead="$single ? null : $speeches . ' ' . \Illuminate\Support\Str::plural('speech', $speeches) . ' by ' . count($people) . ' ' . (count($people) === 1 ? 'member' : 'members')">
<a href="{{ $section['url'] }}" class="!text-white !underline hover:!no-underline" title="See every topic of this proceeding">All of {{ $section['title'] }}</a>
<a href="{{ $weekUrl }}" class="!text-white !underline hover:!no-underline" title="See every debate that week">All debates that week</a>
@if (!$single && $people !== [])
<x-slot:aside>
<x-debates.faces :people="$people" :max="8" :label="count($people) . ' members spoke'" />
</x-slot:aside>
@endif
</x-debates.header>

@if ($isProof)
@include('hansard.proof-notice')
@endif

@if ($single && $topicUrl)
<p class="!mb-0 rounded-md bg-slate-100 px-4 py-3 text-base text-slate-800">This is one speech from a longer debate. <a href="{{ $topicUrl }}#{{ $items->first()->anchor }}" class="font-semibold !text-teal-700 underline hover:!text-teal-900">See the whole debate</a></p>
@endif

@foreach ($items as $item)
@switch($item->type)
@case(HansardType::MinorHeading)
<h4 id="{{ $item->anchor }}" class="text-xl font-semibold text-teal-700">{!! $bodies[$item->epobject_id] !!}</h4>
@break
@case(HansardType::Speech)
@php
$time = substr((string) $item->htime, 0, 5);
$showTime = $item->htime && $time !== '00:00' && $time !== $lastTime;
$lastTime = $time;
@endphp
@include('debates.speech', ['speech' => $item, 'body' => $bodies[$item->epobject_id], 'showTime' => $showTime])
@break
@default
@include('debates.procedural', ['item' => $item, 'body' => $bodies[$item->epobject_id]])
@endswitch
@endforeach

@include('debates.neighbours', ['label' => $single ? 'Other speeches in this debate' : 'Other topics this day'])
</x-states.card>
@endsection
