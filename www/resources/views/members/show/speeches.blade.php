@use('OpenAustralia\TWFY\Parliament\MemberUrls')
<x-members.section id="hansard" title="Most recent appearances in parliament">
@if ($feed)
<x-slot:aside>
<x-members.rss-link :url="WEBPATH . $feed" :theme="$theme" />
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
