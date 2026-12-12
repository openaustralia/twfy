{{-- Whether a state house is the upper or lower one: two stacked bars, with that house's filled. --}}
@props(['upper'])
<span {{ $attributes->class('inline-flex items-center gap-1 text-sm font-semibold') }}>
<svg aria-hidden="true" focusable="false" class="flex-none" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="6" rx="1.5" fill="{{ $upper ? 'currentColor' : 'none' }}"></rect><rect x="3" y="14" width="18" height="6" rx="1.5" fill="{{ $upper ? 'none' : 'currentColor' }}"></rect></svg>
{{ $upper ? 'Upper house' : 'Lower house' }}
</span>
