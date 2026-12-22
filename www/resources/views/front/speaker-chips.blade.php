{{--
Avatar and name chips for who spoke, each linking to where they first speak. $speakers are
HansardSpeakerRosterEntry objects, whose description is already escaped and shows as a tooltip. $moreCount is how
many more spoke. A grid, not a wrapping flex row, so the avatars line up whatever the names' lengths.
--}}
<ul class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1.5 list-none [&>li]:!m-0">
    @foreach ($speakers as $speaker)
        <li class="min-w-0"@if ($speaker->description) title="{!! $speaker->description !!}"@endif>
            {{-- aria-label, not title, so the li's tooltip still shows over the link. --}}
            @if ($speaker->firstSpeechUrl)
                <a href="{{ $speaker->firstSpeechUrl }}"
                    class="flex min-w-0 items-center gap-1.5 !no-underline"
                    aria-label="See {{ $speaker->name }}'s first speech here">
            @else
                <span class="flex min-w-0 items-center gap-1.5">
            @endif
                @if ($speaker->avatarUrl)
                    <img src="{{ $speaker->avatarUrl }}" alt=""
                        class="w-6 h-6 rounded-full flex-shrink-0 object-cover object-top">
                @else
                    <span class="w-6 h-6 rounded-full flex-shrink-0 bg-slate-200 text-slate-600 flex items-center justify-center font-semibold text-[10px]">
                        {{ $speaker->initials }}
                    </span>
                @endif
                <span class="truncate text-xs !text-slate-600{{ $speaker->firstSpeechUrl ? ' hover:!text-teal-700' : '' }}">{{ $speaker->name }}</span>
            @if ($speaker->firstSpeechUrl)
                </a>
            @else
                </span>
            @endif
        </li>
    @endforeach
    @if (!empty($moreCount))
        <li class="text-xs font-medium !text-slate-500">+{{ (int) $moreCount }} more</li>
    @endif
</ul>
