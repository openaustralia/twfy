@extends('layout.legacy')

@section('content')
<x-page>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900"><span aria-hidden="true">✉️</span> Email alerts</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">
@if ($confirming)
We'll email you, no more than once a day, when there is something new.
@else
Get an email when something you care about comes up in parliament. We'll send it no more than once a day.
@endif
</p>
@if ($errors->any())
<div role="alert" class="mb-6 box-border max-w-[720px] rounded-xl border-2 border-solid border-rose-700 bg-rose-50 px-5 py-4">
<ul class="!m-0 !pl-5 text-[15px] leading-loose">
@foreach ($errors->keys() as $name)
<li><a href="#{{ $name }}" class="font-semibold !text-rose-800">{{ $errors->first($name) }}</a></li>
@endforeach
</ul>
</div>
@endif
<form method="post" action="{{ route('alert.store', [], false) }}/" novalidate aria-label="Set up an email alert" class="flex max-w-[800px] flex-col gap-5 rounded-2xl bg-white p-5 shadow-lg md:px-8 md:py-6">
@csrf
@if ($recommended)
<input type="hidden" name="r" value="1">
@endif
@if ($confirming)
<p class="!m-0 text-lg text-slate-900">
Email me when
@if ($person && $keyword !== '')
<strong>{{ $person->full_name }}</strong> mentions <strong>{{ $keyword }}</strong>.
@elseif ($person)
<strong>{{ $person->full_name }}</strong> speaks.
@else
<strong>{{ $keyword }}</strong> is mentioned.
@endif
</p>
@if ($person)
<input type="hidden" name="pid" value="{{ $person->person_id }}">
@endif
@if ($keyword !== '')
<input type="hidden" name="keyword" value="{{ $keyword }}">
@endif
@else
{{-- Shown by the script below, which then shows only the boxes each choice needs. Without it, both boxes show. --}}
<fieldset id="kinds" hidden disabled class="m-0 min-w-0 border-0 p-0">
<legend class="mb-3 p-0 text-lg font-bold text-slate-900">What do you want to hear about?</legend>
<div class="grid gap-3 sm:grid-cols-3">
@foreach ([
    'person' => ['👤', 'A person', 'Every time they speak'],
    'word' => ['💬', 'A word or phrase', 'Whoever says it'],
    'both' => ['👤💬', 'Both', 'Only when that person says it'],
] as $value => [$emoji, $title, $detail])
<label class="box-border flex cursor-pointer items-center gap-3 rounded-xl border-2 border-solid border-slate-300 bg-white p-3 hover:border-teal-700 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-teal-700 sm:flex-col sm:items-start sm:gap-1 sm:p-4">
<input type="radio" name="kind" value="{{ $value }}" @checked($kind === $value) class="sr-only">
<span aria-hidden="true" class="text-2xl leading-tight">{{ $emoji }}</span>
<span class="flex flex-col"><span class="text-base font-bold text-slate-900">{{ $title }}</span><span class="text-sm text-slate-600">{{ $detail }}</span></span>
</label>
@endforeach
</div>
</fieldset>
<p id="both-hint" class="!m-0 text-base text-slate-900">Choose a person, a word or phrase, or both.</p>
<div class="flex flex-wrap items-start gap-5">
<div id="person-box" class="min-w-0 flex-[1_1_220px]">
<label for="pid" class="block text-base font-bold text-slate-900">Person</label>
<p id="pid-hint" class="!m-0 !mt-1 text-sm text-slate-600">Leave this as it is for anyone.</p>
<select id="pid" name="pid" autocomplete="off" class="mt-2 box-border block min-h-[44px] w-full rounded border border-solid border-slate-500 bg-white px-3 py-2.5 text-base text-slate-900">
<option value="">Any Representative or Senator</option>
@foreach (['Representatives' => $representatives, 'Senators' => $senators] as $label => $members)
<optgroup label="{{ $label }}">
@foreach ($members as $member)
<option value="{{ $member->person_id }}" @selected((string) old('pid', $person?->person_id) === (string) $member->person_id)>{{ $member->full_name }}, {{ $member->constituency }}</option>
@endforeach
</optgroup>
@endforeach
</select>
<div id="pid-combobox" hidden class="relative mt-2">
<input id="pid-search" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="pid-options" aria-describedby="pid-hint" autocomplete="off" spellcheck="false" class="box-border block min-h-[44px] w-full rounded border border-solid border-slate-500 bg-white px-3 py-2.5 text-base text-slate-900">
<ul id="pid-options" role="listbox" aria-label="People" hidden class="absolute left-0 right-0 z-10 !m-0 !mt-1 max-h-[22rem] list-none overflow-y-auto rounded border border-solid border-slate-300 bg-white !p-1 shadow-lg"></ul>
</div>
<div id="pid-chosen" hidden role="group" aria-label="Person chosen" class="mt-2 box-border flex items-center gap-3 rounded-xl border border-solid border-slate-300 bg-white p-3 [&[hidden]]:hidden">
<span id="pid-face" class="flex flex-none"></span>
<span class="flex min-w-0 flex-1 flex-col">
<span id="pid-name" class="text-base font-bold text-slate-900"></span>
<span id="pid-place" class="text-sm text-slate-600"></span>
<span id="pid-party" class="text-sm text-slate-600"></span>
</span>
<button id="pid-change" type="button" class="inline-flex min-h-[44px] flex-none cursor-pointer items-center rounded border border-solid border-teal-700 bg-white px-4 py-2 text-base font-semibold text-teal-700 hover:bg-teal-50">Change<span class="sr-only"> person</span></button>
</div>
<p id="pid-error" hidden class="!m-0 !mt-2 text-sm font-semibold text-rose-800"></p>
<p id="pid-status" aria-live="polite" class="sr-only"></p>
<script type="application/json" id="pid-people">@json($people)</script>
<script>
(function () {
  var menu = document.getElementById('pid');
  var select = document.createElement('input');
  var box = document.getElementById('pid-combobox');
  var input = document.getElementById('pid-search');
  var list = document.getElementById('pid-options');
  var status = document.getElementById('pid-status');
  var error = document.getElementById('pid-error');
  var people = JSON.parse(document.getElementById('pid-people').textContent);
  var hint = document.getElementById('pid-hint');
  var card = document.getElementById('pid-chosen');
  var change = document.getElementById('pid-change');
  var chosen = null;
  var matches = [];
  var active = -1;
  var fold = function (text) { return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
  people.forEach(function (person) { person.key = fold(person.name + ' ' + person.place); });

  select.type = 'hidden';
  select.name = 'pid';
  var picked = menu.querySelector('option[selected]');
  select.value = picked ? picked.value : '';
  menu.replaceWith(select);
  input.id = 'pid';
  box.hidden = false;
  hint.textContent = 'Type 3 or more letters of a name or electorate.';

  function close() {
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    active = -1;
  }

  function highlight(index) {
    active = index;
    Array.prototype.forEach.call(list.children, function (item, i) {
      item.setAttribute('aria-selected', i === index ? 'true' : 'false');
      item.classList.toggle('bg-teal-50', i === index);
    });
    if (index < 0) { input.removeAttribute('aria-activedescendant'); return; }
    input.setAttribute('aria-activedescendant', list.children[index].id);
    list.children[index].scrollIntoView({ block: 'nearest' });
  }

  function face(person, size) {
    var picture;
    if (person.photo) {
      picture = document.createElement('img');
      picture.src = person.photo;
      picture.alt = '';
      picture.loading = 'lazy';
      picture.className = size + ' flex-none rounded-full bg-slate-200 object-cover object-top';
    } else {
      picture = document.createElement('span');
      picture.setAttribute('aria-hidden', 'true');
      picture.textContent = person.initials;
      picture.className = size + ' inline-flex flex-none items-center justify-center rounded-full bg-slate-600 text-sm font-bold text-white';
    }
    return picture;
  }

  // Shows the person in place of the search box.
  function show(person) {
    chosen = person;
    select.value = String(person.id);
    select.dataset.name = person.name;
    document.getElementById('pid-face').replaceChildren(face(person, 'h-14 w-14'));
    document.getElementById('pid-name').textContent = person.name;
    document.getElementById('pid-place').textContent = person.house + ', ' + person.place;
    document.getElementById('pid-party').textContent = person.party;
    card.hidden = false;
    box.hidden = hint.hidden = error.hidden = true;
    input.value = '';
    close();
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function choose(person) {
    show(person);
    status.textContent = person.name + ' chosen';
    change.focus();
  }

  // Leaving the search box empty keeps the person chosen before.
  function restore() {
    if (chosen && card.hidden && input.value.trim() === '') { show(chosen); }
  }

  change.addEventListener('click', function () {
    card.hidden = true;
    box.hidden = hint.hidden = false;
    status.textContent = '';
    input.focus();
  });

  function option(person, index) {
    var item = document.createElement('li');
    item.id = 'pid-option-' + index;
    item.setAttribute('role', 'option');
    item.setAttribute('aria-selected', 'false');
    item.className = '!m-0 flex cursor-pointer items-center gap-3 rounded px-2 py-2 hover:bg-teal-50';
    var text = document.createElement('span');
    text.className = 'flex min-w-0 flex-col';
    var name = document.createElement('span');
    name.className = 'font-semibold text-slate-900';
    name.textContent = person.name;
    var where = document.createElement('span');
    where.className = 'text-sm text-slate-600';
    where.textContent = person.house + ', ' + person.place;
    text.append(name, where);
    item.append(face(person, 'h-10 w-10'), text);
    item.addEventListener('mousedown', function (event) { event.preventDefault(); });
    item.addEventListener('click', function () { choose(person); });
    return item;
  }

  function search() {
    var query = fold(input.value.trim());
    list.replaceChildren();
    if (query.length < 3) { matches = []; status.textContent = ''; close(); return; }
    var starts = new RegExp('(^|[\\s\'-])' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    matches = people.filter(function (person) { return person.key.indexOf(query) !== -1; });
    matches.sort(function (a, b) { return starts.test(b.key) - starts.test(a.key); });
    matches = matches.slice(0, 8);
    if (matches.length === 0) {
      var none = document.createElement('li');
      none.className = '!m-0 px-2 py-2 text-sm text-slate-600';
      none.textContent = 'No current Representative or Senator matches';
      list.append(none);
    } else {
      matches.forEach(function (person, index) { list.append(option(person, index)); });
    }
    status.textContent = matches.length === 1 ? '1 person found' : matches.length + ' people found';
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    highlight(-1);
  }

  input.addEventListener('input', function () { select.value = ''; error.hidden = true; search(); });
  input.addEventListener('blur', function () { close(); restore(); });
  input.addEventListener('keydown', function (event) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      if (list.hidden) { search(); }
      if (matches.length === 0) { return; }
      var step = event.key === 'ArrowDown' ? 1 : -1;
      highlight((active + step + matches.length) % matches.length);
    } else if (event.key === 'Enter' && !list.hidden && active >= 0) {
      event.preventDefault();
      choose(matches[active]);
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault();
      close();
    } else if (event.key === 'Escape' && chosen) {
      event.preventDefault();
      input.value = '';
      restore();
      change.focus();
    }
  });
  input.form.addEventListener('submit', function (event) {
    restore();
    if (!select.disabled && input.value.trim() !== '' && select.value === '') {
      event.preventDefault();
      error.textContent = 'Please choose a person from the list';
      error.hidden = false;
      input.setAttribute('aria-describedby', 'pid-hint pid-error');
      input.focus();
    }
  });
  var filled = people.find(function (person) { return String(person.id) === select.value; });
  if (filled) { show(filled); } else { select.value = ''; }
})();
</script>
</div>
<div id="word-box" class="min-w-0 flex-[1_1_220px]">
<x-account.field name="keyword" label="Word or phrase" :value="old('keyword', $keyword)" maxlength="255" hint="One topic per alert. You can set up more later." />
<p class="!m-0 !mt-2 text-sm leading-relaxed text-slate-600">💡 Use quotes for an exact phrase, such as <code class="whitespace-nowrap">"Cole Inquiry"</code>, or a minus sign to leave out a word, such as <code class="whitespace-nowrap">representation -taxation</code>.</p>
</div>
</div>
<p id="summary" aria-live="polite" hidden class="!m-0 rounded-lg bg-teal-50 px-4 py-3 text-base text-slate-900"></p>
<script>
(function () {
  var kinds = document.getElementById('kinds');
  var form = kinds.form;
  var personBox = document.getElementById('person-box');
  var wordBox = document.getElementById('word-box');
  var personName = document.getElementById('pid');
  var person = form.elements.namedItem('pid');
  var word = document.getElementById('keyword');
  var summary = document.getElementById('summary');
  if (!person || person.length) { person = form.querySelector('input[name="pid"]'); }

  function refresh() {
    var kind = form.querySelector('input[name="kind"]:checked').value;
    personBox.hidden = person.disabled = personName.disabled = kind === 'word';
    wordBox.hidden = word.disabled = kind === 'person';
    var who = person.value !== '' ? person.dataset.name : '';
    var what = word.value.trim();
    var text = '';
    if (kind === 'person' && who) { text = who + ' speaks'; }
    if (kind === 'word' && what) { text = 'anyone says ' + what; }
    if (kind === 'both' && who && what) { text = who + ' says ' + what; }
    summary.textContent = text ? '✉️ Set up this alert and we\'ll email you when ' + text + ' in parliament.' : '';
    summary.hidden = text === '';
  }

  kinds.hidden = kinds.disabled = false;
  document.getElementById('both-hint').hidden = true;
  form.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
  refresh();
})();
</script>
@endif
@unless ($signedIn)
<div>
<x-account.field name="email" label="Your email address" type="email" :value="old('email')" autocomplete="email" maxlength="255" hint="We'll email you a link to confirm the alert. If you sign in first, you won't need to." />
</div>
@endunless
<div>
<button type="submit" class="box-border inline-flex min-h-[44px] cursor-pointer items-center rounded border-0 bg-teal-700 px-5 py-2.5 text-base font-semibold text-white hover:bg-teal-800">Set up this alert</button>
</div>
</form>
</x-page>
@endsection
