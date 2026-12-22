{{-- The postcode box, in a white card. $postcode is what was typed, $error why the last try failed. --}}
<form action="{{ WEBPATH }}mp/" method="get" novalidate aria-label="Find your Representative by postcode" class="flex max-w-[640px] flex-col gap-4 rounded-2xl bg-white p-5 shadow-lg md:p-8">
<div>
<label for="pc" class="block text-base font-bold text-slate-900">Your postcode</label>
<p id="pc-hint" class="!m-0 !mt-1 text-sm text-slate-600">An Australian postcode, like 2340.</p>
@if ($error ?? null)
<p id="pc-error" role="alert" class="!m-0 !mt-1 text-[15px] font-semibold text-rose-700"><span class="sr-only">Error: </span>{{ $error }}</p>
@endif
<div class="mt-2 flex flex-wrap gap-3">
<input type="text" id="pc" name="pc" value="{{ $postcode }}" maxlength="10" inputmode="numeric" autocomplete="postal-code" aria-describedby="pc-hint{{ ($error ?? null) ? ' pc-error' : '' }}"@if ($error ?? null) aria-invalid="true"@endif class="box-border block min-h-[44px] w-40 rounded border {{ ($error ?? null) ? 'border-2 border-rose-700' : 'border-slate-500' }} border-solid bg-white px-3 py-2.5 text-base text-slate-900">
<x-account.button variant="primary">Find</x-account.button>
</div>
</div>
<p class="!m-0 text-sm text-slate-600">Or browse <a href="{{ route('representatives.index', [], false) }}" class="font-semibold">all Representatives</a> or <a href="{{ route('senators.index', [], false) }}" class="font-semibold">all Senators</a>.</p>
</form>
