@use('OpenAustralia\TWFY\Parliament\MemberUrls')
<x-members.section id="hansard" title="Most recent appearances in parliament">
@if ($feed)
<x-slot:aside>
<p class="!m-0 flex items-center gap-1.5 text-sm">
<a href="{{ WEBPATH . $feed }}" class="inline-flex min-h-[44px] items-center gap-1.5 {{ $theme->link }} !underline" title="XML version of this person's recent appearances">
<x-icon path="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16M5 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2z" />
RSS feed
</a>
<span>(<a href="{{ WEBPATH }}help/#rss" class="{{ $theme->link }} !underline" title="An explanation of what RSS feeds are for">?</a>)</span>
</p>
</x-slot:aside>
@endif
@if ($speeches === null)
<p class="!m-0 !mb-5 text-base !text-slate-700">Recent appearances are unavailable right now.</p>
@elseif (!$speeches)
<p class="!m-0 !mb-5 text-base !text-slate-700">No data to display.</p>
@else
{{-- The title and extract are HTML from the database and the search highlighter. --}}
<x-members.speech-cards :speeches="$speeches" :theme="$theme" />
@endif
<a href="{{ MemberUrls::speeches($person->id) }}#n4" class="box-border inline-flex min-h-[44px] items-center gap-2.5 rounded border-2 border-solid {{ $theme->outline }} px-5 py-2.5 text-base font-semibold !no-underline">More of {{ $profile->name() }}’s recent appearances
<x-icon path="M5 12h14M12 5l7 7-7 7" />
</a>
</x-members.section>
