{{-- The top of a State parliaments page: what it is about, its title and a line of links to nearby pages. --}}
@props(['title', 'eyebrow' => null, 'section' => null])
<div>
@if ($eyebrow)
<p class="text-lg font-bold uppercase tracking-wide text-teal-700">{{ $eyebrow }}</p>
@endif
@if ($section)
<p class="mt-1 text-base font-semibold text-slate-600">{{ $section }}</p>
@endif
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">{{ $title }}</h2>
<div class="mt-3 flex items-center gap-4 text-sm text-slate-600">{{ $slot }}</div>
<hr class="mt-4 border-0 border-t border-slate-200">
</div>
