{{-- A small submit button. The secondary variant is for a change that takes something away. --}}
@props(['variant' => 'primary'])
<button type="submit" {{ $attributes->merge(['class' => 'rounded px-3 py-1 text-xs font-semibold ' . ($variant === 'secondary' ? 'border border-solid border-slate-300 bg-white text-slate-700 hover:bg-slate-50' : 'bg-teal-700 !text-white hover:bg-teal-600')]) }}>{{ $slot }}</button>
