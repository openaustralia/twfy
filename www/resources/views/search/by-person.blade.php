{{-- Who says the words the most: $byPerson is a Search\UseByPerson. --}}
<div class="flex flex-wrap items-baseline justify-between gap-3 border-0 border-b border-solid border-slate-200 pb-4">
<h3 class="!m-0 text-lg font-bold text-slate-900">Who says this the most</h3>
@include('search.order-nav', ['current' => 'person'])
</div>
@if ($byPerson->people->isEmpty() && $byPerson->unattributed === 0)
<p class="!mb-0 !mt-3 text-slate-700">Nothing matched {{ $description ?: 'your search' }}. Try fewer words, or search every parliament.</p>
@else
<p class="!mb-0 !mt-3 text-sm text-slate-600">Speeches {{ $description }}. Only the exact words searched for are counted.</p>
@if ($byPerson->limitReached)
<p class="!mb-0 !mt-2 text-sm text-slate-600">Only the latest {{ number_format(\OpenAustralia\TWFY\Search\UseByPerson::limit()) }} speeches are counted.</p>
@endif
<table class="!mb-0 mt-4 w-full border-collapse text-left text-sm">
<thead>
<tr class="border-0 border-b border-solid border-slate-200 text-slate-600">
<th scope="col" class="py-2 pr-3 font-semibold">Person</th>
<th scope="col" class="py-2 pr-3 text-right font-semibold">Speeches</th>
<th scope="col" class="py-2 font-semibold">When</th>
</tr>
</thead>
<tbody>
@foreach ($byPerson->people as $row)
@php($member = $row['member'])
<tr class="border-0 border-b border-solid border-slate-100">
<td class="py-3 pr-3">
<a href="{{ request()->fullUrlWithQuery(['pid' => $member->person_id, 'o' => null, 'p' => null]) }}" class="font-semibold">{{ $member->full_name }}</a>
@php($about = implode(', ', array_filter([$member->party_name, ...$member->positions])))
@if ($about !== '')
<span class="block text-slate-600">{{ $about }}</span>
@endif
</td>
<td class="py-3 pr-3 text-right tabular-nums">{{ number_format($row['speeches']) }}</td>
<td class="whitespace-nowrap py-3">{{ $row['first']->format('M Y') }}@if ($row['first']->format('Y-m') !== $row['last']->format('Y-m')) – {{ $row['last']->format('M Y') }}@endif</td>
</tr>
@endforeach
@if ($byPerson->unattributed > 0)
<tr>
<td class="py-3 pr-3 text-slate-600">Headings, procedural text and unknown speakers</td>
<td class="py-3 pr-3 text-right tabular-nums">{{ number_format($byPerson->unattributed) }}</td>
<td class="py-3"></td>
</tr>
@endif
</tbody>
</table>
@endif
