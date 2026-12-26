@extends('layout.legacy')
@use('OpenAustralia\TWFY\Models\User')

@section('content')
<x-page>
<x-page-title class="!mb-2">Join OpenAustralia.org.au</x-page-title>
<x-page-lede>Join for free to manage your subscriptions to elected representatives and what they say in Australia's houses of parliament. Already joined? <x-account.link href="{{ route('login', [], false) }}">Log in</x-account.link>.</x-page-lede>
<x-account.error-summary />
<form method="post" action="{{ WEBPATH }}user/?pg=join" novalidate aria-label="Join OpenAustralia.org.au" class="flex max-w-[800px] flex-col gap-8 rounded-2xl bg-white p-5 shadow-lg md:p-8">
@csrf
<fieldset class="m-0 flex min-w-0 flex-col gap-5 border-0 p-0">
<legend class="mb-4 p-0 text-xl font-bold text-slate-900">About you</legend>
<p class="!m-0 text-[15px] text-slate-700">Enter a first name, a last name, or both.</p>
<div class="flex flex-wrap gap-5">
<x-account.field name="first_name" label="First name" :value="old('first_name')" autocomplete="given-name" maxlength="255" />
<x-account.field name="last_name" label="Last name" :value="old('last_name')" autocomplete="family-name" maxlength="255" />
</div>
<div>
<x-account.field name="email" label="Email address" type="email" :value="old('email')" autocomplete="email" maxlength="255" hint="We'll email you a link to confirm it's yours." />
</div>
<div class="flex flex-wrap gap-5">
<x-account.field name="password" label="Password" type="password" autocomplete="new-password" :maxlength="User::PASSWORD_MAX" :hint="'At least ' . User::PASSWORD_MIN . ' characters.'" />
<x-account.field name="password_confirmation" label="Type it again" type="password" autocomplete="new-password" :maxlength="User::PASSWORD_MAX" hint="So we know it's right." />
</div>
</fieldset>

<x-account.news />

<div class="border-0 border-t border-solid border-slate-200 pt-6">
<p class="!m-0 !mb-4 text-[15px] text-slate-700">By joining, you agree to our <x-account.link href="{{ route('houserules', [], false) }}/">house rules</x-account.link>. Our <x-account.link href="{{ route('privacy', [], false) }}/">privacy policy</x-account.link> says how we look after your details.</p>
<x-account.button variant="primary">Join</x-account.button>
</div>
</form>
</x-page>
@endsection
