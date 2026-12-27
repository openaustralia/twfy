@extends('layout.legacy')

@section('content')
<x-page>
<div role="alert" class="max-w-[720px]">
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">This link doesn't work</h1>
<p class="!m-0 text-lg leading-relaxed text-slate-700">The link may be incomplete. If you copied it from an email, check you copied all of it, or follow it from the email again.</p>
<p class="!m-0 !mt-4 text-base leading-relaxed text-slate-700">If it still doesn't work, <a href="mailto:{{ CONTACTEMAIL }}">email us</a> and we'll help.</p>
</div>
</x-page>
@endsection
