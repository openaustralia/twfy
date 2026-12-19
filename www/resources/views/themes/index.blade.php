@extends('layout.legacy')

@section('content')
<div class="mx-auto w-full max-w-[1280px] space-y-8 px-4 pb-12 pt-6 md:px-8">
<h2 class="text-3xl font-bold leading-tight text-slate-900 md:text-4xl">Themes</h2>
@foreach ($houses as $house)
<section>
<h3 class="text-2xl font-bold text-slate-900">{{ $house['name'] }}</h3>
@if ($house['themes'] === [])
<p class="mt-2 text-slate-700">No themes yet.</p>
@else
<p class="mt-1 text-slate-600">{{ \Illuminate\Support\Carbon::parse($house['month'])->format('F Y') }}</p>
<ol class="mt-3 list-decimal space-y-1 pl-6 text-slate-800">
@foreach ($house['themes'] as $theme)
<li>{{ $theme->label }} <span class="text-slate-500">({{ $theme->sitting_days }} sitting days)</span></li>
@endforeach
</ol>
@endif
</section>
@endforeach
</div>
@endsection
