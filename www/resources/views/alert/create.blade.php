@extends('layout.legacy')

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
<form method="post" action="{{ route('alert.store', [], false) }}/" novalidate aria-label="Set up an email alert" class="flex max-w-[800px] flex-col gap-6 rounded-2xl bg-white p-5 shadow-lg md:p-8">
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
<div>
<label for="pid" class="block text-base font-bold text-slate-900">Person</label>
<p class="!m-0 !mt-1 text-sm text-slate-600">Leave this as anyone to be alerted about a word or phrase whoever says it.</p>
<select id="pid" name="pid" class="mt-2 box-border block min-h-[44px] w-full max-w-[480px] rounded border border-solid border-slate-500 bg-white px-3 py-2.5 text-base text-slate-900">
<option value="">Any Representative or Senator</option>
@foreach (['Representatives' => $representatives, 'Senators' => $senators] as $label => $members)
<optgroup label="{{ $label }}">
@foreach ($members as $member)
<option value="{{ $member->person_id }}" @selected((string) old('pid', $person?->person_id) === (string) $member->person_id)>{{ $member->full_name }}, {{ $member->constituency }}</option>
@endforeach
</optgroup>
@endforeach
</select>
</div>
<x-account.field name="keyword" label="Word or phrase" :value="old('keyword', $keyword)" maxlength="255" hint="Alerts use the same rules as search. Enter one topic per alert." />
@endif
@unless ($signedIn)
<x-account.field name="email" label="Your email address" type="email" :value="old('email')" autocomplete="email" maxlength="255" hint="We'll email you a link to confirm the alert. If you sign in first, you won't need to." />
@endunless
<div>
<button type="submit" class="box-border inline-flex min-h-[44px] cursor-pointer items-center rounded border-0 bg-teal-700 px-5 py-2.5 text-base font-semibold text-white hover:bg-teal-800">Set up this alert</button>
</div>
</form>
</x-page>
@endsection
