{{-- Why a state's debates and members are added by hand. --}}
@props(['state'])
@if ($state->manualReason())
<div {{ $attributes->class('flex items-start gap-3 rounded-lg border border-solid border-amber-300 bg-amber-50 px-4 py-3 text-[15px] text-slate-800') }}>
<svg aria-hidden="true" class="mt-0.5 h-5 w-5 flex-none text-amber-700" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd"/></svg>
<p class="!m-0"><strong>Manual only.</strong> {{ $state->manualReason() }}</p>
</div>
@endif
