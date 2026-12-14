{{-- Overlapping photos of the people who spoke, or their initials where there is no photo, then how many more. --}}
@props(['people', 'max', 'label', 'size' => 'large'])
@php($sizes = $size === 'large' ? 'h-9 w-9 -ml-2 text-xs' : 'h-7 w-7 -ml-1.5 text-[10px]')
<span {{ $attributes->class('flex flex-none items-center pl-2') }} role="img" aria-label="{{ $label }}">
@foreach (array_slice($people, 0, $max) as $person)
@if ($person['photo'])
<img src="{{ $person['photo'] }}" alt="" title="{{ $person['name'] }}" class="{{ $sizes }} flex-none rounded-full border-2 border-solid border-white bg-slate-200 object-cover">
@else
<span aria-hidden="true" title="{{ $person['name'] }}" class="{{ $sizes }} inline-flex flex-none items-center justify-center rounded-full border-2 border-solid border-white bg-slate-600 font-bold text-white">{{ $person['initials'] }}</span>
@endif
@endforeach
@if (count($people) > $max)
<span aria-hidden="true" class="ml-2 text-sm text-slate-600">+{{ count($people) - $max }}</span>
@endif
</span>
