{{-- Opens a row menu's forms over the users list. Each form comes from the user's own page, which the menu still opens without JavaScript. --}}
<dialog id="user-dialog" aria-labelledby="user-dialog-title" class="box-border max-h-[90vh] w-[calc(100vw-2rem)] max-w-xl overflow-y-auto overscroll-contain rounded-xl border-0 bg-white p-0 shadow-xl backdrop:bg-slate-900/50">
<div class="sticky top-0 z-10 flex items-center justify-between gap-4 border-0 border-b border-solid border-slate-200 bg-white py-3 pl-6 pr-3">
<h2 id="user-dialog-title" class="!m-0 min-w-0 truncate !text-lg !font-semibold !text-slate-900"></h2>
<x-admin.close />
</div>
<div data-body class="p-6"></div>
</dialog>
<script>
(function (dialog) {
  var body = dialog.querySelector('[data-body]');
  // Counts the forms asked for, so a slow reply can't replace a newer form.
  var asked = 0;

  // Shows the form in a page's HTML. Without one, such as when signed out, it opens that page instead.
  function show(html, page) {
    var form = new DOMParser().parseFromString(html, 'text/html').querySelector('#user-form');
    if (!form) { location.href = page; return; }
    body.replaceChildren(document.adoptNode(form));
    if (!dialog.open) { dialog.showModal(); }
    (body.querySelector('[aria-invalid]') || body.querySelector('input:not([type=hidden]), button')).focus();
  }

  // Puts a row's menu beside its button, above it when there is no room below.
  document.querySelectorAll('[data-actions]').forEach(function (menu) {
    menu.addEventListener('beforetoggle', function (event) {
      if (event.newState !== 'open') { return; }
      var button = document.querySelector('[popovertarget="' + menu.id + '"]').getBoundingClientRect();
      var above = innerHeight - button.bottom < 150;
      menu.style.position = 'absolute';
      menu.style.margin = 0;
      menu.style.inset = scrollY + (above ? button.top - 4 : button.bottom + 4) + 'px ' + (document.documentElement.clientWidth - button.right) + 'px auto auto';
      menu.style.transform = above ? 'translateY(-100%)' : '';
    });
  });

  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-dialog]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
    event.preventDefault();
    var request = ++asked;
    // Closing the menu first puts focus on its button, where closing the dialog returns it.
    link.closest('[popover]').hidePopover();
    dialog.querySelector('h2').textContent = link.dataset.dialog;
    fetch(link.href).then(function (response) { return response.text(); })
      .then(function (html) { if (request === asked) { show(html, link.href); } })
      .catch(function () { if (request === asked) { location.href = link.href; } });
  });

  dialog.addEventListener('submit', function (event) {
    var form = event.target;
    var save = form.querySelector('button[type=submit]');
    var request = asked;
    var title = dialog.querySelector('h2').textContent;
    event.preventDefault();
    save.disabled = true;
    fetch(form.action, { method: 'POST', body: new FormData(form) }).then(function (response) {
      // A change redirects, and a refused save draws the form again with the reasons.
      if (response.redirected) {
        var list = new URL(location.href);
        list.searchParams.set('result', new URL(response.url).searchParams.get('result'));
        location.href = list;
        return;
      }
      return response.text().then(function (html) {
        if (request === asked) { show(html, form.action); return; }
        // The dialog has moved on to a newer form, which this reply must not replace.
        alert('Sorry, an earlier change was not saved: ' + title + '. Please try again.');
      });
    }).catch(function () {
      save.disabled = false;
      alert('Sorry, that did not work. Please try again.');
    });
  });

  dialog.querySelector('button').addEventListener('click', function () { dialog.close(); });
})(document.currentScript.previousElementSibling);
</script>
