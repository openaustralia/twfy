{{-- A corner ribbon on a state's card, with a ? that pops up the reason. --}}
@props(['id', 'label', 'reason', 'colour', 'icon'])
<p class="absolute -right-14 top-9 m-0 flex w-56 rotate-45 items-center justify-center gap-2 {{ $colour }} py-1 text-xs font-bold uppercase tracking-wide text-white shadow">
<svg aria-hidden="true" class="h-3 w-3 flex-none" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="{{ $icon }}" clip-rule="evenodd"/></svg>
{{ $label }}
<button type="button" popovertarget="{{ $id }}" class="flex h-4 w-4 cursor-help items-center justify-center rounded-full bg-white text-[0.65rem] font-bold text-slate-900" aria-label="{{ $slot }}">?</button>
</p>
<p id="{{ $id }}" popover class="m-auto max-w-xs rounded-lg border border-solid border-slate-300 bg-white p-4 text-sm text-slate-800 shadow-lg">{{ $reason }}</p>
