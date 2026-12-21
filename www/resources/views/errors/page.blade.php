@extends('layout.legacy')

@section('content')
<div class="max-w-3xl px-4 pb-12 pt-6 md:px-8">
<h2 class="!m-0 text-2xl font-extrabold leading-tight text-slate-900">{{ $title }}</h2>
<p>{{ $text }}</p>
@if ($notFound)
<p>We try to keep old links working when a new version of a day's Hansard comes out, but we may have missed one. If a link on this site brought you here, please <a href="/contact/">tell us</a> so we can fix it.</p>
<ul>
<li><a href="/search/">Search the debates</a> if you're looking for something said in Parliament.</li>
<li>Use the menu above to find Representatives, Senators and the debates.</li>
</ul>
@endif
</div>
@endsection
