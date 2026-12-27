@extends('layout.legacy')

@section('content')
<x-page>
<x-page-title class="!mb-2">{{ $heading ?? 'Find your Representative' }}</x-page-title>
<x-page-lede>Enter your postcode to find who represents you in parliament.</x-page-lede>
@include('members.postcode-form')
</x-page>
@endsection
