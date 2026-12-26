@extends('layout.legacy')
@use('Illuminate\Support\HtmlString')

@section('content')
<x-page>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Email alerts</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">
@if ($confirming)
We'll email you, no more than once a day, when there is something new.
@else
Get an email, no more than once a day, when a person speaks in parliament, when a word or phrase is mentioned, or when a person mentions it.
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
<div class="flex flex-col gap-6 lg:flex-row lg:items-start">
<form method="post" action="{{ route('alert.store', [], false) }}/" novalidate aria-label="Set up an email alert" class="flex min-w-0 max-w-[800px] flex-1 flex-col gap-5 rounded-2xl bg-white p-5 shadow-lg md:px-8 md:py-6">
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
<p class="!m-0 text-base text-slate-900">Choose a person, a word or phrase, or both.</p>
<div class="flex flex-wrap items-start gap-5">
<div class="min-w-0 flex-[1_1_220px]">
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
  document.getElementById('pid-hint').textContent = 'Type 3 or more letters of a name or electorate.';
  var chosen = people.find(function (person) { return String(person.id) === select.value; });
  input.value = chosen ? chosen.name : '';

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

  function choose(person) {
    select.value = String(person.id);
    input.value = person.name;
    error.hidden = true;
    status.textContent = person.name + ' chosen';
    close();
  }

  function option(person, index) {
    var item = document.createElement('li');
    item.id = 'pid-option-' + index;
    item.setAttribute('role', 'option');
    item.setAttribute('aria-selected', 'false');
    item.className = '!m-0 flex cursor-pointer items-center gap-3 rounded px-2 py-2 hover:bg-teal-50';
    var face;
    if (person.photo) {
      face = document.createElement('img');
      face.src = person.photo;
      face.alt = '';
      face.width = 40;
      face.height = 40;
      face.loading = 'lazy';
      face.className = 'h-10 w-10 flex-none rounded-full bg-slate-200 object-cover object-top';
    } else {
      face = document.createElement('span');
      face.setAttribute('aria-hidden', 'true');
      face.textContent = person.initials;
      face.className = 'inline-flex h-10 w-10 flex-none items-center justify-center rounded-full bg-slate-600 text-sm font-bold text-white';
    }
    var text = document.createElement('span');
    text.className = 'flex min-w-0 flex-col';
    var name = document.createElement('span');
    name.className = 'font-semibold text-slate-900';
    name.textContent = person.name;
    var where = document.createElement('span');
    where.className = 'text-sm text-slate-600';
    where.textContent = person.house + ', ' + person.place;
    text.append(name, where);
    item.append(face, text);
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
  input.addEventListener('blur', close);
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
    }
  });
  input.form.addEventListener('submit', function (event) {
    if (input.value.trim() !== '' && select.value === '') {
      event.preventDefault();
      error.textContent = 'Please choose a person from the list, or clear this box.';
      error.hidden = false;
      input.setAttribute('aria-describedby', 'pid-hint pid-error');
      input.focus();
    }
  });
})();
</script>
</div>
@php $keywordHint = new HtmlString('One topic per alert. <a href="#choosing-words" class="!text-teal-700">Tips for choosing your words</a>'); @endphp
<x-account.field name="keyword" label="Word or phrase" :value="old('keyword', $keyword)" maxlength="255" :hint="$keywordHint" />
</div>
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
@unless ($confirming)
<aside aria-label="Help with alerts" class="box-border max-w-[800px] rounded-2xl bg-white p-5 text-[15px] leading-relaxed text-slate-700 shadow-md lg:w-[320px] lg:flex-none lg:p-6">
<h2 class="!m-0 !mb-2 !block !p-0 text-lg font-bold text-slate-900">How alerts work</h2>
<ul class="!m-0 !pl-5">
<li><strong>Every time someone speaks:</strong> choose the person and leave the word or phrase empty.</li>
<li><strong>Every time something is mentioned:</strong> enter a word or phrase and don't choose a person.</li>
<li><strong>Only when someone mentions something:</strong> fill in both.</li>
</ul>
<p class="!m-0 !mt-3">Use one alert for each topic or person. You can set up as many as you like.</p>
<h2 id="choosing-words" class="!m-0 !mb-2 !mt-6 !block !p-0 text-lg font-bold text-slate-900">Choosing your words</h2>
<ul class="!m-0 !pl-5">
<li>Use quotes for an exact phrase: <code>"Cole Inquiry"</code></li>
<li>Use a minus sign to leave out a word: <code class="whitespace-nowrap">representation -taxation</code></li>
</ul>
</aside>
@endunless
</div>
</x-page>
@endsection
