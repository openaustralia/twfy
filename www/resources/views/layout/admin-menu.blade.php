{{-- The admin sections in a drawer that slides in from the left, opened by a button in the site menu. PAGE::menu() draws it for admins only. --}}
<div>
<button type="button" aria-label="Open admin menu" aria-haspopup="dialog" aria-controls="admin-menu" class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-md border border-solid border-slate-500 bg-transparent p-0 text-slate-200 hover:border-slate-300 hover:bg-white/10 hover:text-white">
<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 5h14M3 10h14M3 15h14"/></svg>
</button>
<dialog id="admin-menu" aria-label="Admin menu" class="admin-drawer fixed inset-y-0 left-0 right-auto m-0 h-dvh max-h-none w-80 max-w-[85vw] overflow-y-auto overscroll-contain rounded-r-xl border-0 bg-white p-0 text-left shadow-xl backdrop:bg-slate-900/50">
<div class="min-h-full pb-6">
<div class="sticky top-0 flex items-center justify-between border-0 border-b border-solid border-slate-200 bg-white py-3 pl-5 pr-3">
<img src="{{ IMAGEPATH }}openaustraliaorg2026.png" width="180" height="22" alt="OpenAustralia.org">
<button type="button" data-close aria-label="Close admin menu" class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent p-0 text-slate-600 hover:bg-slate-100 hover:text-slate-900">
<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
</button>
</div>
<nav aria-label="Admin" class="px-4 pt-3">
<ul class="!m-0 list-none !p-0">
@foreach ($sections as $link)
<x-admin.menu-link :link="$link" />
@endforeach
</ul>
</nav>
</div>
</dialog>
<script>
(function (root) {
  var drawer = root.querySelector('dialog');
  root.querySelector('button').addEventListener('click', function () { drawer.showModal(); });
  drawer.querySelector('[data-close]').addEventListener('click', function () { drawer.close(); });
  // The dimmed page behind is part of the dialog, so a click there lands on the dialog itself.
  drawer.addEventListener('click', function (event) { if (event.target === drawer) { drawer.close(); } });
})(document.currentScript.parentNode);
</script>
</div>
