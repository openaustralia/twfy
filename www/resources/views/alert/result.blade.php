@extends('layout.legacy')

@section('content')
<x-page>
<div role="status" class="max-w-[720px]">
@switch ($outcome)
@case ('added')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your alert has been added</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll get an email on any day when {{ $criteria }} in parliament.</p>
@break
@case ('confirming')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Check your email</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">We've sent you an email with a link. Follow it to confirm your address and start the alert.</p>
@break
@case ('existing')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">You already have this alert</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You're already subscribed to this alert, so we haven't added it again.</p>
@break
@default
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">We couldn't add this alert</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">Sorry, something went wrong. Please try again, or <a href="mailto:{{ CONTACTEMAIL }}">let us know</a>.</p>
@endswitch
</div>
@if (in_array($outcome, ['added', 'existing'], true))
<p class="!m-0 !mt-6 max-w-[720px] text-base leading-relaxed text-slate-700">
@if ($advert === 'word')
We can also email you when a word or phrase is mentioned in parliament, such as your town or an issue you care about.
@else
We can also email you when a particular Representative or Senator speaks in parliament.
@endif
<a href="{{ route('alert.create', [], false) }}/" class="font-semibold">Set up another alert</a>
</p>
@endif
@if ($suggestions !== [])
<div class="mt-6 max-w-[720px]">
<p class="!m-0 text-base text-slate-700">People who follow the same person also follow:</p>
<ul class="!m-0 !mt-2 !pl-5 text-base leading-loose">
@foreach ($suggestions as $suggestion)
<li><a href="{{ route('alert.create', [], false) }}/?{{ \Illuminate\Support\Arr::query(['only' => 1, 'pid' => $suggestion['pid'], 'r' => 1]) }}">Email me whenever {{ $suggestion['name'] }} speaks</a></li>
@endforeach
</ul>
</div>
@endif
</x-page>
@endsection
