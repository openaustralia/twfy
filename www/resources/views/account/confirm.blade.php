@extends('layout.legacy')

@section('content')
<x-page>
<form method="post" action="{{ route('user.confirm.act', [], false) }}/" class="flex max-w-[720px] flex-col gap-6">
@csrf
<input type="hidden" name="t" value="{{ $token }}">
<div>
<x-page-title class="!mb-2">Confirm your email address</x-page-title>
<p class="!m-0 text-lg leading-relaxed text-slate-700 [overflow-wrap:anywhere]">Press the button to confirm <strong>{{ $email }}</strong> and log in.</p>
</div>
<div>
<x-account.button variant="primary">Confirm and log in</x-account.button>
</div>
</form>
</x-page>
@endsection
