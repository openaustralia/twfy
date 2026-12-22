{{--
One "Latest Activity" column. $items come from LatestActivity: each 'title' and topic 'title' is already-safe HTML
from Hansard, and each speaker is a HansardSpeakerRosterEntry. [&>li]:!m-0 undoes layout.css's bare li margin.
--}}
<div>
    <h3 class="mb-3 flex items-center gap-2 text-lg font-semibold text-slate-900">
        {{-- Heroicons "building-library" (MIT). --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
            class="h-5 w-5 {{ $iconColorClass }}" aria-hidden="true">
            <path d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75Z" />
        </svg>
        {{ $chamberName }}
        <span class="text-sm font-normal text-slate-500">&middot; {{ $date }}</span>
    </h3>
    <ul class="list-none divide-y divide-solid divide-slate-100 border-y border-solid border-slate-100 [&>li]:!m-0">
        @foreach ($items as $item)
            <li class="px-2 py-2.5">
                <p class="font-semibold text-slate-900">{!! $item['title'] !!}</p>
                @if ($item['topics'])
                    <ul class="mt-1 list-none space-y-0.5 [&>li]:!m-0">
                        @foreach ($item['topics'] as $topic)
                            <li class="text-sm">
                                <a href="{{ $topic['url'] }}" class="!text-slate-600 hover:!text-teal-700 !no-underline hover:!underline">{!! $topic['title'] !!}</a>
                            </li>
                        @endforeach
                        @if ($item['moreTopicsCount'] > 0)
                            <li class="text-xs font-medium !text-slate-500">+{{ (int) $item['moreTopicsCount'] }} more</li>
                        @endif
                    </ul>
                @endif
                @if ($item['speakers'])
                    @include('front.speaker-chips', ['speakers' => $item['speakers'], 'moreCount' => $item['moreSpeakersCount']])
                @endif
            </li>
        @endforeach
    </ul>
    <a href="{{ $dayUrl }}" class="mt-4 inline-block font-semibold !text-teal-800 hover:!text-teal-600 !no-underline">View
        all from {{ $viewAllLabel }} &rarr;</a>
</div>
