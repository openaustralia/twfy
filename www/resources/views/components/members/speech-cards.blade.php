{{-- A person's recent speeches as cards. Each has a url, title, date, iso date and extract; the title and extract are HTML. --}}
@props(['speeches', 'theme'])
<ul class="!m-0 !mb-5 flex list-none flex-col gap-4 !p-0">
@foreach ($speeches as $speech)
<li class="!m-0 rounded-lg border border-solid border-slate-300 bg-white p-5">
<div class="mb-2.5 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
<a href="{{ $speech['url'] }}" class="text-lg font-bold {{ $theme->link }} !underline">{!! $speech['title'] !!}</a>
<time datetime="{{ $speech['iso'] }}" class="text-sm !text-slate-600">{{ $speech['date'] }}</time>
</div>
<blockquote class="!m-0 max-w-[72ch] text-base leading-relaxed !text-slate-700">“{!! $speech['extract'] !!}”</blockquote>
</li>
@endforeach
</ul>
