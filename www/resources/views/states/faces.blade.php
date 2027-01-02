{{-- The panel a face opens, and the box that finds a member by name. Both read the faces already on the page. Without JavaScript each face links to its member's page. --}}
<template id="member-panel">
    <li class="relative !m-0 box-border flex-[0_0_100%] px-[3px] pb-3.5 pt-2">
        <span data-caret aria-hidden="true" class="absolute top-0.5 box-border h-3 w-3 rotate-45 border-0 border-l border-t border-solid border-slate-300 bg-slate-50"></span>
        <section class="flex items-start gap-4 rounded-lg border border-solid border-slate-300 bg-slate-50 p-4">
            <span data-picture aria-hidden="true"></span>
            <div class="min-w-0 flex-1">
                <h4 data-name class="!m-0 !p-0 text-lg font-bold text-slate-900"></h4>
                <dl data-facts class="!m-0 !mt-2 flex flex-wrap gap-x-7 gap-y-2 text-sm"></dl>
                <p data-note class="!m-0 !mt-2.5 text-sm text-slate-900"></p>
                <a data-go class="mt-3.5 inline-block whitespace-nowrap rounded bg-teal-700 px-4 py-2.5 text-sm font-semibold !text-white !no-underline hover:bg-teal-800">Go to their page</a>
            </div>
            <button data-close type="button" aria-label="Close" class="-mr-2 -mt-2 flex h-11 w-11 flex-none cursor-pointer items-center justify-center rounded border-0 bg-transparent p-0 text-slate-600 hover:bg-slate-200"><x-icon path="M6 6l12 12M18 6L6 18" /></button>
        </section>
    </li>
</template>
<script>
(function () {
    var faces = Array.prototype.slice.call(document.querySelectorAll('[data-facts-for]'));
    var template = document.getElementById('member-panel');
    var status = document.getElementById('find-status');
    var panel = null;
    var open = null;

    // A copy of a face's photo or initials, at another size.
    function picture(face, size) {
        var copy = face.firstElementChild.cloneNode(true);
        copy.classList.remove('h-[38px]', 'w-[38px]');
        copy.classList.add('flex-none', size === 72 ? 'h-[72px]' : 'h-9', size === 72 ? 'w-[72px]' : 'w-9');
        if (copy.tagName === 'IMG') {
            copy.width = copy.height = size;
        }
        return copy;
    }

    // Puts the panel after the last face in the open face's row.
    function place() {
        var item = open.parentElement;
        var focused = panel.contains(document.activeElement) ? document.activeElement : null;
        panel.remove();
        var last = item;
        while (last.nextElementSibling && last.nextElementSibling.offsetTop === item.offsetTop) {
            last = last.nextElementSibling;
        }
        last.after(panel);
        panel.querySelector('[data-caret]').style.left = (item.offsetLeft - item.parentElement.offsetLeft + 16) + 'px';
        if (focused) {
            focused.focus({ preventScroll: true });
        }
    }

    function close() {
        if (!open) {
            return;
        }
        open.setAttribute('aria-expanded', 'false');
        panel.remove();
        panel = open = null;
    }

    function show(face) {
        close();
        open = face;
        var name = face.getAttribute('aria-label');
        var facts = JSON.parse(face.dataset.factsFor);
        panel = template.content.firstElementChild.cloneNode(true);
        panel.querySelector('section').setAttribute('aria-label', name);
        panel.querySelector('[data-picture]').replaceWith(picture(face, 72));
        panel.querySelector('[data-name]').textContent = name;
        Object.keys(facts).forEach(function (label) {
            var fact = document.createElement('div');
            var term = document.createElement('dt');
            var value = document.createElement('dd');
            term.className = 'text-slate-600';
            value.className = '!m-0 font-semibold text-slate-900';
            term.textContent = label;
            value.textContent = facts[label];
            fact.append(term, value);
            panel.querySelector('[data-facts]').append(fact);
        });
        var note = panel.querySelector('[data-note]');
        note.textContent = face.dataset.note || '';
        note.hidden = !face.dataset.note;
        var go = panel.querySelector('[data-go]');
        go.href = face.href;
        go.setAttribute('aria-label', 'Go to their page, ' + name);
        panel.querySelector('[data-close]').addEventListener('click', dismiss);
        face.setAttribute('aria-expanded', 'true');
        place();
        status.textContent = [name].concat(Object.keys(facts).map(function (label) { return label + ', ' + facts[label]; })).join('. ');
    }

    function dismiss() {
        var face = open;
        close();
        face.focus();
    }

    function go(face) {
        show(face);
        face.focus({ preventScroll: true });
        face.scrollIntoView({ block: 'center' });
    }

    faces.forEach(function (face) {
        face.setAttribute('aria-expanded', 'false');
        face.addEventListener('click', function (event) {
            // A second choice, or asking for a new tab, follows the link.
            if (face === open || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            show(face);
        });
    });
    document.querySelectorAll('[data-opens]').forEach(function (link) {
        var face = document.getElementById(link.dataset.opens);
        link.addEventListener('click', function (event) {
            if (face && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                event.preventDefault();
                go(face);
            }
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && open && (panel.contains(event.target) || event.target === open)) {
            dismiss();
        }
    });
    window.addEventListener('resize', function () {
        if (open) {
            place();
        }
    });
    document.getElementById('faces-hint').textContent = 'Choose a face to see who it is, then choose it again to go to their page.';

    // Finding a member by name.
    var input = document.getElementById('find');
    var box = document.getElementById('find-box');
    var list = document.getElementById('find-list');
    var more = document.getElementById('find-more');
    var SHOWN = 6;
    var matches = [];
    var active = 0;
    var fold = function (text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/’/g, '\'').toLowerCase(); };
    var people = faces.map(function (face) {
        var name = face.getAttribute('aria-label');
        return { face: face, name: name, key: fold(name), house: face.closest('[data-house]').dataset.house };
    });

    function hide() {
        box.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function highlight(index) {
        active = index;
        Array.prototype.forEach.call(list.children, function (item, i) {
            item.setAttribute('aria-selected', i === index ? 'true' : 'false');
            item.classList.toggle('bg-teal-50', i === index);
        });
        input.setAttribute('aria-activedescendant', list.children[index].id);
    }

    function choose(person) {
        input.value = person.name;
        hide();
        go(person.face);
    }

    function option(person, index) {
        var item = document.createElement('li');
        var text = document.createElement('span');
        var name = document.createElement('span');
        var house = document.createElement('span');
        item.id = 'find-option-' + index;
        item.setAttribute('role', 'option');
        item.className = '!m-0 flex min-h-12 cursor-pointer items-center gap-3 rounded px-2.5 py-1';
        text.className = 'flex min-w-0 flex-col';
        name.className = 'text-[15px] font-semibold text-slate-900';
        house.className = 'text-[13px] text-slate-600';
        name.textContent = person.name;
        house.textContent = person.house;
        text.append(name, house);
        item.append(picture(person.face, 36), text);
        item.addEventListener('mouseenter', function () { highlight(index); });
        item.addEventListener('click', function () { choose(person); });
        return item;
    }

    function search() {
        var query = fold(input.value.trim());
        if (query === '') {
            matches = [];
            status.textContent = '';
            hide();
            return;
        }
        // Names with a word that starts with what was typed come first.
        var starts = function (person) { return (' ' + person.key.replace(/['-]/g, ' ')).indexOf(' ' + query.replace(/['-]/g, ' ')) !== -1 ? 0 : 1; };
        var found = people.filter(function (person) { return person.key.indexOf(query) !== -1; });
        found.sort(function (a, b) { return starts(a) - starts(b); });
        matches = found.slice(0, SHOWN);
        list.replaceChildren.apply(list, matches.map(option));
        list.hidden = matches.length === 0;
        more.textContent = found.length === 0 ? 'No members match. Check the spelling, or try a last name.' : (found.length - SHOWN) + ' more. Keep typing to narrow the list.';
        more.hidden = found.length > 0 && found.length <= SHOWN;
        status.textContent = found.length === 1 ? '1 member matches' : found.length + ' members match';
        box.hidden = false;
        input.setAttribute('aria-expanded', matches.length > 0 ? 'true' : 'false');
        input.removeAttribute('aria-activedescendant');
        if (matches.length > 0) {
            highlight(0);
        }
    }

    box.addEventListener('mousedown', function (event) { event.preventDefault(); });
    input.addEventListener('input', search);
    input.addEventListener('blur', hide);
    input.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (box.hidden) {
                search();
            } else if (matches.length > 0) {
                highlight((active + (event.key === 'ArrowDown' ? 1 : matches.length - 1)) % matches.length);
            }
        } else if (event.key === 'Enter' && !box.hidden && matches.length > 0) {
            event.preventDefault();
            choose(matches[active]);
        } else if (event.key === 'Escape' && !box.hidden) {
            event.preventDefault();
            hide();
        }
    });
    document.getElementById('finder').hidden = false;
})();
</script>
