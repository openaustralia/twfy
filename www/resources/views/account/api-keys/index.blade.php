@extends('layout.legacy')

@section('content')
<x-page>
<x-account.link href="{{ route('account.show', [], false) }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-[15px] font-semibold">
<x-icon path="M15 18l-6-6 6-6" size="16" />
Back to your details
</x-account.link>
<p class="!m-0 !mt-2 text-sm font-semibold uppercase tracking-wider text-teal-700">Your account</p>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your API keys</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">A key lets your code use the <x-account.link href="{{ WEBPATH }}api/">OpenAustralia API</x-account.link>. Keep it to yourself, as anyone who has it can make calls as you.</p>
<x-account.error-summary />
<x-account.status />

<div class="flex flex-wrap items-start gap-6">
<section aria-labelledby="keys-heading" class="min-w-0 flex-[999_1_520px]">
<h2 id="keys-heading" class="sr-only">Your keys</h2>
@if ($keys->isEmpty())
<x-card class="!shadow-lg">
<p class="!m-0 text-[15px] text-slate-600">You don't have any API keys yet. Make one with the form on this page.</p>
</x-card>
@else
<ul class="!m-0 flex list-none flex-col gap-5 !p-0">
@foreach ($keys as $key)
<li class="!ml-0">
<x-card aria-labelledby="key-{{ $key->id }}-name" :class="session('newKeyId') === $key->id ? '!shadow-lg ring-2 ring-teal-600' : '!shadow-lg'">
<div class="flex flex-wrap items-start justify-between gap-3">
<div class="min-w-0">
<h3 id="key-{{ $key->id }}-name" class="!m-0 !block !p-0 text-xl font-bold text-slate-900 [overflow-wrap:anywhere]">{{ $key->name ?? 'Unnamed key' }}</h3>
<p class="!m-0 !mt-1 text-sm text-slate-600">{{ $key->commercial ? 'Commercial use' : 'Non-commercial use' }}@if ($key->createdAt()), made on <time datetime="{{ $key->createdAt()->toDateString() }}">{{ $key->createdAt()->format('j F Y') }}</time>@endif · <x-account.api-key-expiry :api-key="$key" /></p>
</div>
<x-account.button :href="route('account.api-keys.edit', ['apiKey' => $key->id], false)">
<x-icon path="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" size="18" />
Rename or delete<span class="sr-only"> {{ $key->name ?? 'unnamed key' }}</span>
</x-account.button>
</div>
<p class="!m-0 !mt-4 text-sm font-semibold text-slate-700">Key</p>
<code class="mt-1 block select-all break-all rounded-lg border border-solid border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-base text-slate-900">{{ $key->api_key }}</code>
<x-account.api-key-usage :usage="$usage[$key->api_key]" class="!mt-4" />
</x-card>
</li>
@endforeach
</ul>
<p class="!mx-0 !mt-4 text-sm text-slate-600">Calls are counted by the time they reach us.</p>
@endif
</section>

<x-card aria-labelledby="new-key-heading" class="flex-[1_1_320px]">
<h2 id="new-key-heading" class="!m-0 !mb-1 !block !p-0 text-xl font-bold text-slate-900">Make a new key</h2>
<p class="!m-0 !mb-5 text-[15px] leading-relaxed text-slate-600">You can have as many keys as you need, for example one for each project.</p>
<form method="post" action="{{ route('account.api-keys.store', [], false) }}" novalidate aria-labelledby="new-key-heading" class="flex flex-col gap-5">
@csrf
<div class="flex">
<x-account.field name="name" label="Name" :value="old('name')" :maxlength="\OpenAustralia\TWFY\Models\ApiKey::NAME_MAX" hint="So you can tell your keys apart, such as the name of your project." />
</div>

<fieldset class="m-0 min-w-0 border-0 p-0" @error('expires_in') aria-describedby="expires_in-error" @enderror>
<legend class="mb-1 p-0 text-base font-bold text-slate-900">Expires after</legend>
@error('expires_in')
<p id="expires_in-error" class="!m-0 mb-1 text-[15px] font-semibold text-rose-700"><span class="sr-only">Error: </span>{{ $message }}</p>
@enderror
<div id="expires_in" class="flex flex-wrap gap-x-6 gap-y-1">
@foreach ($expiryDays as $days)
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input type="radio" name="expires_in" value="{{ $days }}" @checked((string) old('expires_in', '90') === (string) $days) class="m-0 h-[22px] w-[22px] accent-teal-700">{{ $days === 365 ? '1 year' : "$days days" }}</label>
@endforeach
</div>
</fieldset>

<fieldset class="m-0 min-w-0 border-0 p-0" @error('commercial') aria-describedby="commercial-error" @enderror>
<legend class="mb-1 p-0 text-base font-bold text-slate-900">What it's for</legend>
@error('commercial')
<p id="commercial-error" class="!m-0 mb-1 text-[15px] font-semibold text-rose-700"><span class="sr-only">Error: </span>{{ $message }}</p>
@enderror
<div id="commercial" class="flex flex-wrap gap-x-6 gap-y-1">
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input type="radio" name="commercial" value="0" @checked(old('commercial') === '0') class="m-0 h-[22px] w-[22px] accent-teal-700">Non-commercial use</label>
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input type="radio" name="commercial" value="1" @checked(old('commercial') === '1') class="m-0 h-[22px] w-[22px] accent-teal-700">Commercial use</label>
</div>
</fieldset>

<div>
<label for="reason" class="block text-base font-bold text-slate-900">How you'll use it</label>
<p id="reason-hint" class="!m-0 !mt-1 text-sm text-slate-600">A sentence or two is plenty. It helps us understand how people use the API.</p>
@error('reason')
<p id="reason-error" class="!m-0 !mt-1 text-[15px] font-semibold text-rose-700"><span class="sr-only">Error: </span>{{ $message }}</p>
@enderror
<textarea id="reason" name="reason" rows="4" maxlength="2000" aria-describedby="reason-hint{{ $errors->has('reason') ? ' reason-error' : '' }}" @error('reason') aria-invalid="true" @enderror class="mt-2 box-border block w-full rounded border {{ $errors->has('reason') ? 'border-2 border-rose-700' : 'border-slate-500' }} border-solid bg-white px-3 py-2.5 text-base text-slate-900">{{ old('reason') }}</textarea>
</div>

<div>
<x-account.button variant="primary">
<x-icon path="M12 5v14M5 12h14" size="18" />
Make key
</x-account.button>
</div>
</form>
</x-card>
</div>
</x-page>
@endsection
