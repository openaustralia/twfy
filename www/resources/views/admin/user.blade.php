<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Users', $users_url], [$user ? $user->fullName() : 'Unknown user', null]]" />
@if ($user === null)
<x-admin.note>There is no user with that id. <x-admin.link :href="$users_url">Back to the users</x-admin.link></x-admin.note>
@else
<x-admin.status :result="$saved ? ['text' => 'The details were saved.', 'good' => true] : (isset($errors['form']) ? ['text' => $errors['form'], 'good' => false] : null)" class="mb-4 max-w-xl" />
<x-admin.note class="max-w-xl">User {{ $user->user_id }}, {{ $user->status }}. Change roles on the <a href="{{ $users_url }}" class="!text-teal-700 !no-underline hover:!underline">users list</a>, which records each change.@unless ($can_edit) Only a Superuser can change these details.@endunless</x-admin.note>
<form method="post" action="{{ $form_url }}" class="mt-4 flex max-w-xl flex-col gap-4">
<input type="hidden" name="token" value="{{ $token }}">
<fieldset @disabled(!$can_edit) class="!m-0 flex flex-col gap-4 border-0 !p-0">
@foreach (['firstname' => 'First name', 'lastname' => 'Last name', 'email' => 'Email address'] as $name => $label)
<div>
<label for="{{ $name }}" class="block text-sm font-semibold text-slate-900">{{ $label }}</label>
@isset ($errors[$name])<p id="{{ $name }}-error" class="!m-0 text-sm font-semibold text-rose-700">{{ $errors[$name] }}</p>@endisset
<input id="{{ $name }}" name="{{ $name }}" type="{{ $name === 'email' ? 'email' : 'text' }}" maxlength="255" value="{{ $values[$name] }}" @isset($errors[$name]) aria-invalid="true" aria-describedby="{{ $name }}-error" @endisset class="mt-1 box-border block w-full rounded border border-solid border-slate-300 bg-white px-3 py-2 text-sm">
</div>
@endforeach
@if ($can_edit)
<div>
<label for="password" class="block text-sm font-semibold text-slate-900">New password</label>
<p class="!m-0 text-sm text-slate-600">Leave both password boxes empty to keep the current one.</p>
@isset ($errors['password'])<p id="password-error" class="!m-0 text-sm font-semibold text-rose-700">{{ $errors['password'] }}</p>@endisset
<input id="password" name="password" type="password" autocomplete="new-password" @isset($errors['password']) aria-invalid="true" aria-describedby="password-error" @endisset class="mt-1 box-border block w-full rounded border border-solid border-slate-300 bg-white px-3 py-2 text-sm">
</div>
<div>
<label for="password_confirmation" class="block text-sm font-semibold text-slate-900">New password again</label>
<input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="mt-1 box-border block w-full rounded border border-solid border-slate-300 bg-white px-3 py-2 text-sm">
</div>
@endif
<x-admin.toggle name="confirmed" label="Email address confirmed" :checked="$values['confirmed']" />
<x-admin.toggle name="deleted" label="Deleted, so they can't sign in" :checked="$values['deleted']" />
<x-admin.toggle name="optin" label="Gets emails about OpenAustralia" :checked="$values['optin']" />
</fieldset>
@if ($can_edit)
<div><x-admin.button>Save</x-admin.button></div>
@endif
</form>
@endif
