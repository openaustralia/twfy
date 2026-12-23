@extends('layout.legacy')

@section('content')
<x-page>
<p class="!m-0 text-sm font-semibold uppercase tracking-wider text-teal-700">Your account</p>
<x-page-title class="!mb-8">Your details</x-page-title>
<x-account.status />
<div class="flex flex-wrap items-start gap-6">
@include('account.details')
@include('account.alerts')
</div>
</x-page>
@endsection
