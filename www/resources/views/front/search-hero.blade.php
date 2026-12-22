{{--
"Search Hansard" hero. $keyword fills in the box when arriving from an alert email's link. $popularSearchesLabel is
FrontPageView::popularSearchesLabel()'s already-safe HTML, or null when there's nothing to show yet.
--}}
<section class="mx-4 mb-8 box-border rounded-lg bg-[#26343b] p-6 text-white shadow-md md:mx-8 md:p-8">
    <h2 class="!text-white mb-2 text-2xl font-semibold">🔎 Search Hansard</h2>
    <p class="mb-5 text-lg text-slate-200">Find speeches, debates and decisions from Australia's Federal Parliament.</p>
    <form action="{{ $searchUrl }}" method="get" class="flex flex-col gap-3 sm:flex-row">
        <label for="hero-search" class="sr-only">Search Hansard</label>
        <input type="text" name="s" id="hero-search" maxlength="100" class="!m-0 !min-w-0 !w-full box-border rounded border-0 px-4 py-3 text-base text-slate-900 shadow-sm" value="{{ $keyword }}" placeholder="Search by topic, person or phrase">
        {{-- Teal 700 and 800 keep white text above 4.5:1; teal 600 is 3.74:1. --}}
        <button type="submit" class="rounded bg-teal-700 px-6 py-3 font-semibold text-white shadow-sm hover:bg-teal-800">Search</button>
    </form>
    @if ($popularSearchesLabel !== null)
        <p class="!mb-0 !mt-4 text-sm text-slate-200 [&_a]:!text-teal-200 [&_a:hover]:!text-white">Popular searches today: {!! $popularSearchesLabel !!}</p>
    @endif
</section>
