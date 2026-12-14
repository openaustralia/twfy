{{-- Links to the items either side of this one. $previous and $next are each a title and url, or null, and $noun names what they are, such as "debate". --}}
@if ($previous || $next)
<nav aria-label="{{ ucfirst(\Illuminate\Support\Str::plural($noun)) }} either side" class="grid gap-4 sm:grid-cols-2 {{ !empty($bottom) ? 'border-0 border-t border-solid border-slate-200 pt-6' : '' }}">
@if ($previous)
<a href="{{ $previous['url'] }}" rel="prev" class="group flex items-center gap-3 rounded-md border border-solid border-slate-200 p-3 !no-underline hover:bg-slate-50">
<span class="flex h-10 w-10 flex-none items-center justify-center rounded-full {{ $theme->icon }}"><x-icon path="M19 12H5M12 19l-7-7 7-7" /></span>
<span class="min-w-0">
<span class="block text-lg font-bold {{ $theme->link }} group-hover:underline">Previous {{ $noun }}</span>
<span class="mt-1 block text-sm text-slate-600">{{ $previous['title'] }}</span>
</span>
</a>
@else
<span class="hidden sm:block"></span>
@endif
@if ($next)
<a href="{{ $next['url'] }}" rel="next" class="group flex items-center justify-end gap-3 rounded-md border border-solid border-slate-200 p-3 text-right !no-underline hover:bg-slate-50">
<span class="min-w-0">
<span class="block text-lg font-bold {{ $theme->link }} group-hover:underline">Next {{ $noun }}</span>
<span class="mt-1 block text-sm text-slate-600">{{ $next['title'] }}</span>
</span>
<span class="flex h-10 w-10 flex-none items-center justify-center rounded-full {{ $theme->icon }}"><x-icon path="M5 12h14M12 5l7 7-7 7" /></span>
</a>
@endif
</nav>
@endif
