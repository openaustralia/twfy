{{-- The "Manual only" corner ribbon, for a state whose debates are added by hand. --}}
@props(['state'])
<x-states.ribbon :id="'manual-' . $state->value" label="Manual only" :reason="$state->manualReason()" colour="bg-amber-700" icon="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z">Why {{ $state->title() }} is manual only</x-states.ribbon>
