@extends('layout.legacy')

@section('content')
<x-page>
<div class="space-y-6">
<h2 class="!m-0 text-2xl font-extrabold text-slate-900 md:text-3xl">Search debates</h2>
<x-card>
@include('search.form')
</x-card>
<x-card>
<h3 class="!mt-0 text-lg font-bold text-slate-900">Tips for searching</h3>
@include('help.search-tips')
</x-card>
</div>
</x-page>
@endsection
