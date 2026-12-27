{{-- The search box, with the person searched, the order and the houses chosen carried along. --}}
<form action="{{ route('search') }}" method="get" role="search" class="flex flex-wrap items-end gap-3">
<div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
<label for="search-words" class="text-sm font-semibold text-slate-700">Search debates</label>
<input id="search-words" type="search" name="s" value="{{ $words ?? '' }}" class="h-11 rounded border border-solid border-slate-300 px-3 text-base" placeholder="A word, a phrase in quotes, or a person">
</div>
@isset($person)
@if ($person)
<input type="hidden" name="pid" value="{{ $person->person_id }}">
@endif
@endisset
@foreach ($chosen ?? [] as $key)
<input type="hidden" name="in[]" value="{{ $key }}">
@endforeach
@foreach ($filters ?? [] as $name => $value)
<input type="hidden" name="{{ $name }}" value="{{ $value }}">
@endforeach
@if (\OpenAustralia\TWFY\Http\Requests\SearchRequest::ORDERS[$order ?? 'date'])
<input type="hidden" name="o" value="{{ \OpenAustralia\TWFY\Http\Requests\SearchRequest::ORDERS[$order ?? 'date'] }}">
@endif
<button type="submit" class="h-11 cursor-pointer rounded border-0 bg-teal-700 px-5 font-semibold text-white hover:bg-teal-800">Search</button>
</form>
