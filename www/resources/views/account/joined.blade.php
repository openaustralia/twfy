@extends('layout.legacy')

@section('content')
<x-page>
<div role="status" class="max-w-[720px]">
@if ($sent)
<x-page-title class="!mb-2">Check your email</x-page-title>
<p class="!m-0 text-lg leading-relaxed text-slate-700 [overflow-wrap:anywhere]">We've emailed a link to <strong>{{ $email }}</strong>. Follow it to confirm your address, then you can log in.</p>
@else
<x-page-title class="!mb-2">We couldn't send your email</x-page-title>
<p class="!m-0 text-lg leading-relaxed text-slate-700 [overflow-wrap:anywhere]">You've joined, but we couldn't email the link that confirms <strong>{{ $email }}</strong>. <x-account.link href="{{ route('login', [], false) }}">Log in</x-account.link> and we'll try sending it again, or <a href="mailto:{{ CONTACTEMAIL }}">let us know</a>.</p>
@endif
</div>
</x-page>
@endsection
