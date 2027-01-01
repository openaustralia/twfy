@extends('layout.legacy')

@section('content')
<x-page>
<div role="alert" class="max-w-[720px]">
<x-page-title class="!mb-2">This link doesn't work</x-page-title>
<p class="!m-0 text-lg leading-relaxed text-slate-700">The link may be incomplete. If you copied it from an email, check you copied all of it, or <x-account.link href="{{ route('login', [], false) }}">log in</x-account.link> and we'll send you a new email.</p>
<p class="!m-0 !mt-4 text-base leading-relaxed text-slate-700">If it still doesn't work, <a href="mailto:{{ CONTACTEMAIL }}">email us</a> and we'll help.</p>
</div>
</x-page>
@endsection
