{{-- The pages in an admin section, down the left of each one. On a phone they fold away above the page. --}}
<details class="border-0 border-b border-solid border-slate-200 px-4 py-3 md:hidden">
<summary class="cursor-pointer text-sm font-semibold text-slate-800">{{ $section }} menu</summary>
<nav aria-label="{{ $section }}">
<ul class="!mx-0 !mb-0 !mt-2 list-none !p-0 pl-2">
@foreach ($links as $link)
<x-admin.menu-link :link="$link" />
@endforeach
</ul>
</nav>
</details>
<nav aria-label="{{ $section }}" class="hidden w-64 shrink-0 border-0 border-r border-solid border-slate-200 px-4 py-4 md:block">
<p class="!mx-3 !mb-2 !mt-0 text-xs font-semibold text-slate-600">{{ $section }}</p>
<ul class="!m-0 list-none !p-0">
@foreach ($links as $link)
<x-admin.menu-link :link="$link" />
@endforeach
</ul>
</nav>
