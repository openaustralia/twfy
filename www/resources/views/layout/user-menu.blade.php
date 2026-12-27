{{-- The signed-in person's name in the site menu, which opens their own links. user_bar.php draws it. --}}
<details id="user-menu" class="relative">
<summary class="flex cursor-pointer list-none items-center gap-1.5 rounded px-2 py-1 text-sm font-semibold hover:bg-white/10 hover:text-white [&::-webkit-details-marker]:hidden {{ $current ? 'text-white' : 'text-slate-200' }}">
<span class="max-w-[14rem] truncate">{{ $name }}</span>
<svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 4.5L6 8l3.5-3.5"/></svg>
</summary>
<ul class="absolute left-0 z-50 !m-0 !mt-2 w-44 list-none rounded-lg bg-white !p-2 shadow-lg ring-1 ring-slate-200 md:left-auto md:right-0">
<li class="!m-0 !p-0"><a href="{{ $detailsUrl }}" @if ($current) aria-current="page" @endif class="block rounded-md px-3 py-2 text-sm !no-underline !text-slate-800 hover:bg-slate-100 {{ $current ? 'font-semibold' : '' }}">My details</a></li>
<li class="!m-0 !p-0"><a href="{{ $logoutUrl }}" class="block rounded-md px-3 py-2 text-sm !no-underline !text-slate-800 hover:bg-slate-100">Log out</a></li>
</ul>
</details>
<script>
(function (menu) {
  var close = function () { menu.removeAttribute('open'); };
  document.addEventListener('click', function (event) { if (!menu.contains(event.target)) { close(); } });
  menu.addEventListener('keydown', function (event) { if (event.key === 'Escape') { close(); menu.querySelector('summary').focus(); } });
})(document.currentScript.previousElementSibling);
</script>
