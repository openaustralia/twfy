{{-- A link in an admin menu, from Admin\Menu. The one you are on has a bar at its left. --}}
@props(['link'])
<li class="relative !m-0 !p-0">
@if ($link['current'])
<span class="absolute inset-y-1.5 -left-2 w-1 rounded-full bg-teal-600"></span>
@endif
<a href="{{ $link['url'] }}" @if ($link['current']) aria-current="{{ $link['current'] }}" @endif class="flex items-center gap-3 rounded-md px-3 py-2 text-sm !no-underline !text-slate-800 {{ $link['current'] ? 'bg-slate-100 font-semibold' : 'hover:bg-slate-100' }}">@if ($link['icon'])<x-admin.icon :name="$link['icon']" class="text-slate-500" />@endif{{ $link['title'] }}</a>
</li>
