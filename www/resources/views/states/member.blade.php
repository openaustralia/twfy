@use('OpenAustralia\TWFY\Parliament\MemberUrls')
@extends('layout.legacy')

@section('content')
<div class="mx-auto box-border w-full max-w-[1280px] px-4 pb-12 pt-4 md:px-8">
<x-states.breadcrumbs class="mb-3" :chamber="$house" :trail="[['Members', route('states.members', [$house->state()->value, $house->slug()], false)], [$profile->name(), null]]" />
@include('members.show.summary')
<x-states.manual-notice class="mb-6" :state="$house->state()" />
<div class="lg:flex lg:items-start lg:gap-8">
@if ($feed)
<div class="min-w-0 flex-1 space-y-8">
@include('members.show.speaking')
<x-members.section id="hansard" title="Most recent appearances in parliament">
<x-slot:aside>
<x-members.rss-link :url="$feed" :theme="$theme" />
</x-slot:aside>
@if ($speeches->isEmpty())
<p class="!m-0 !mb-5 text-base !text-slate-700">No speeches have been loaded yet.</p>
@else
<x-members.speech-cards :speeches="$speeches" :theme="$theme" />
<a href="{{ MemberUrls::speeches($person->id) }}" class="box-border inline-flex min-h-[44px] items-center gap-2.5 rounded border-2 border-solid {{ $theme->outline }} px-5 py-2.5 text-base font-semibold !no-underline">All speeches by {{ $profile->name() }}
<x-icon path="M5 12h14M12 5l7 7-7 7" />
</a>
@endif
</x-members.section>
</div>
@endif
<aside aria-label="More about this person" class="mt-8 flex flex-col gap-5 {{ $feed ? 'lg:mt-0 lg:w-80 lg:flex-none' : 'w-full lg:flex-row' }}">
<x-members.donate :theme="$theme" />
@if ($links)
<x-members.panel title="More useful links for this person">
@include('members.show.links', ['class' => $theme->link . ' !underline', 'listClass' => '!m-0 !pl-5 text-base !text-slate-700'])
</x-members.panel>
@endif
@if ($house->state()->value === 'nt')
<x-states.ask-for-profiles />
@endif
<x-members.journalist />
</aside>
</div>
</div>
@endsection
