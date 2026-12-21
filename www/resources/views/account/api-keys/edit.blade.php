@extends('layout.legacy')

@section('content')
<x-page>
<x-account.link href="{{ route('account.api-keys.index', [], false) }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-[15px] font-semibold">
<x-icon path="M15 18l-6-6 6-6" size="16" />
Back to your API keys
</x-account.link>
<p class="!m-0 !mt-2 text-sm font-semibold uppercase tracking-wider text-teal-700">API key</p>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900 [overflow-wrap:anywhere]">{{ $key->name ?? 'Unnamed key' }}</h1>
<p class="!m-0 !mb-6 text-[15px] text-slate-600">{{ $key->commercial ? 'Commercial use' : 'Non-commercial use' }} · <x-account.api-key-expiry :api-key="$key" /></p>
<x-account.error-summary />

<div class="flex max-w-[800px] flex-col gap-6">
<x-card aria-labelledby="usage-heading" class="!shadow-lg">
<h2 id="usage-heading" class="!m-0 !mb-3 !block !p-0 text-xl font-bold text-slate-900">Calls made with this key</h2>
<code class="mb-4 block select-all break-all rounded-lg border border-solid border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-base text-slate-900">{{ $key->api_key }}</code>
<x-account.api-key-usage :usage="$usage" />
</x-card>

<x-card aria-labelledby="rename-heading">
<h2 id="rename-heading" class="!m-0 !mb-4 !block !p-0 text-xl font-bold text-slate-900">Rename the key</h2>
<form method="post" action="{{ route('account.api-keys.update', ['apiKey' => $key->id], false) }}" novalidate aria-labelledby="rename-heading" class="flex flex-col gap-5">
@csrf
@method('PUT')
<div class="flex">
<x-account.field name="name" label="Name" :value="old('name', $key->name)" :maxlength="\OpenAustralia\TWFY\Models\ApiKey::NAME_MAX" />
</div>
<div>
<x-account.button variant="primary">
<x-icon path="M20 6 9 17l-5-5" size="18" />
Save name
</x-account.button>
</div>
</form>
</x-card>

<x-card aria-labelledby="delete-heading" class="border-2 border-solid border-rose-200">
<h2 id="delete-heading" class="!m-0 !mb-2 !block !p-0 text-xl font-bold text-slate-900">Delete the key</h2>
<p class="!m-0 !mb-4 text-[15px] leading-relaxed text-slate-700">The key stops working straight away, and anything using it will get an error. You can't undo this, but you can make a new key at any time.</p>
<form method="post" action="{{ route('account.api-keys.destroy', ['apiKey' => $key->id], false) }}">
@csrf
@method('DELETE')
<button type="submit" class="box-border inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded border-0 bg-rose-700 px-5 py-2.5 text-base font-semibold text-white shadow hover:bg-rose-800">
<x-icon path="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" size="18" />
Delete this key
</button>
</form>
</x-card>
</div>
</x-page>
@endsection
