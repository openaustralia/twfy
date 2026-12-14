{{-- Links to the items either side of this one. $previous and $next are each a title and url, or null. --}}
@if ($previous || $next)
<nav aria-label="{{ $label }}" class="flex flex-wrap justify-between gap-4 border-0 border-t border-solid border-slate-200 pt-6 text-base">
@if ($previous)
<a href="{{ $previous['url'] }}" rel="prev" class="!text-teal-700 underline hover:!text-teal-900">&larr; {{ $previous['title'] }}</a>
@else
<span></span>
@endif
@if ($next)
<a href="{{ $next['url'] }}" rel="next" class="ml-auto text-right !text-teal-700 underline hover:!text-teal-900">{{ $next['title'] }} &rarr;</a>
@endif
</nav>
@endif
