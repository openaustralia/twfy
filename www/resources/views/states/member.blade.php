@extends('layout.legacy')

@section('content')
<div class="mx-auto w-full max-w-[1280px] px-4 pb-12 pt-4 md:px-8">
@include('members.show.summary')
<div class="min-w-0 space-y-8">
<x-members.section id="hansard" title="Most recent appearances in parliament">
@if ($speeches->isEmpty())
<p class="!m-0 !mb-5 text-base !text-slate-700">No speeches have been loaded yet.</p>
@else
<x-members.speech-cards :speeches="$speeches" :theme="$theme" />
@endif
<a href="{{ route('states.nsw.debates', $house->slug(), false) }}" class="box-border inline-flex min-h-[44px] items-center gap-2.5 rounded border-2 border-solid {{ $theme->outline }} px-5 py-2.5 text-base font-semibold !no-underline">All {{ $house->title() }} debates
<x-icon path="M5 12h14M12 5l7 7-7 7" />
</a>
</x-members.section>
</div>
</div>
@endsection
