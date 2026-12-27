{{-- What else to sign up for: another kind of alert, and people that followers of the same person also follow. --}}
@if ($showAdvert)
<p class="!m-0 !mt-6 max-w-[720px] text-base leading-relaxed text-slate-700">
@if ($advert === 'word')
We can also email you when a word or phrase is mentioned in parliament, such as your town or an issue you care about.
@else
We can also email you when a particular Representative or Senator speaks in parliament.
@endif
<a href="{{ route('alert.create', [], false) }}/" class="font-semibold">Set up another alert</a>
</p>
@endif
@if ($suggestions !== [])
<div class="mt-6 max-w-[720px]">
<p class="!m-0 text-base text-slate-700">People who follow the same person also follow:</p>
<ul class="!m-0 !mt-2 !pl-5 text-base leading-loose">
@foreach ($suggestions as $suggestion)
<li><a href="{{ route('alert.create', [], false) }}/?{{ \Illuminate\Support\Arr::query(['only' => 1, 'pid' => $suggestion['pid'], 'r' => 1]) }}">Email me whenever {{ $suggestion['name'] }} speaks</a></li>
@endforeach
</ul>
</div>
@endif
