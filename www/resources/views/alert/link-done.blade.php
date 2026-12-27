@extends('layout.legacy')

@section('content')
<x-page>
<div role="status" class="max-w-[720px]">
@switch ($action)
@case ('confirm')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your alert is confirmed</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll get an email on any day when {{ $criteria ?? 'your alert matches' }} in parliament. That's normally the day after, but it can be later.</p>
@break
@case ('delete')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your alert has stopped</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You won't get this alert any more. Your other alerts haven't changed.</p>
@break
@case ('undelete')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your alert has started again</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You'll get an email again on any day when {{ $criteria ?? 'your alert matches' }} in parliament.</p>
@break
@case ('unsubscribe')
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">You've been unsubscribed</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">You won't get any more email alerts at this address.</p>
@break
@endswitch
</div>
@if ($action === 'delete')
<form method="post" action="{{ route('alert.undelete.act', [], false) }}/" class="mt-6">
<input type="hidden" name="t" value="{{ $token }}">
<x-account.button>Start this alert again</x-account.button>
</form>
@elseif ($action === 'unsubscribe')
<p class="!m-0 !mt-6 text-base text-slate-700">Changed your mind? <a href="{{ route('alert.create', [], false) }}/" class="font-semibold">Set up an alert</a> at any time.</p>
@else
@include('alert.more', ['showAdvert' => true])
@endif
</x-page>
@endsection
