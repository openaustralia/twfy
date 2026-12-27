<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Users', $users_url], [$user ? $user->fullName() : 'Unknown user', null]]" />
@if ($user === null)
<x-admin.note>There is no user with that id. <x-admin.link :href="$users_url">Back to the users</x-admin.link></x-admin.note>
@else
{{-- The users list lifts this form out of the page and shows it in a dialog. --}}
<div id="user-form">
<x-admin.status :result="isset($errors['form']) ? ['text' => $errors['form'], 'good' => false] : $result" class="mb-4 max-w-xl" />
<x-admin.note class="max-w-xl">User {{ $user->user_id }}, {{ $user->status }}{{ $user->deleted ? ', deleted' : '' }}.@unless ($can_edit) Only a Superuser can change these details.@endunless</x-admin.note>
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
@if ($roles)
<div>
<label for="new_role" class="block text-sm font-semibold text-slate-900">Role</label>
<p class="!m-0 text-sm text-slate-600">Administrators and Superusers can open the admin pages, and Moderators can moderate comments.</p>
@isset ($errors['new_role'])<p id="new_role-error" class="!m-0 text-sm font-semibold text-rose-700">{{ $errors['new_role'] }}</p>@endisset
<select id="new_role" name="new_role" @isset($errors['new_role']) aria-invalid="true" aria-describedby="new_role-error" @endisset class="mt-1 box-border block w-full rounded border border-solid border-slate-300 bg-white px-3 py-2 text-sm">
@foreach ($roles as $each)
<option @selected($each === $role)>{{ $each }}</option>
@endforeach
</select>
</div>
@endif
<x-admin.toggle name="confirmed" label="Email address confirmed" :checked="$values['confirmed']" />
<x-admin.toggle name="optin" label="Gets emails about OpenAustralia" :checked="$values['optin']" />
</fieldset>
@if ($can_edit)
<div><x-admin.button>Save</x-admin.button></div>
@endif
</form>
</div>
@endif
