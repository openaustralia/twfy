@extends('layout.legacy')

@section('content')
<x-page>
<form method="post" action="{{ route('alert.' . $action . '.act', [], false) }}/" class="flex max-w-[720px] flex-col gap-6">
<input type="hidden" name="t" value="{{ $token }}">
<div>
@switch ($action)
@case ('confirm')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Confirm your alert</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">Press the button to start getting an email on any day when {{ $criteria ?? 'your alert matches' }} in parliament.</p>
@break
@case ('delete')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Stop this alert?</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll stop getting an email when {{ $criteria ?? 'this alert matches' }} in parliament. Your other alerts won't change.</p>
@break
@case ('undelete')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Start this alert again?</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll get an email again on any day when {{ $criteria ?? 'this alert matches' }} in parliament.</p>
@break
@case ('unsubscribe')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Unsubscribe from all alerts?</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll stop getting every email alert at this address.</p>
@break
@endswitch
</div>
<div>
<x-account.button variant="primary">
@switch ($action)
@case ('confirm') Start this alert @break
@case ('delete') Stop this alert @break
@case ('undelete') Start this alert again @break
@case ('unsubscribe') Unsubscribe from all alerts @break
@endswitch
</x-account.button>
</div>
</form>
</x-page>
@endsection
