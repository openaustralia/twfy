{{-- Asks before deleting a user or emailing them a password reset link. The users list shows it in a dialog. --}}
<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Users', $users_url], [$user->fullName(), null]]" />
<div id="user-form">
<form method="post" action="{{ $form_url }}" class="max-w-xl">
<input type="hidden" name="token" value="{{ $token }}">
<input type="hidden" name="do" value="{{ $action }}">
@if ($deleting)
<p class="!mt-0 text-sm text-slate-700">Delete {{ $user->fullName() }} ({{ $user->email }})? They'll be signed out and won't be able to sign in again. Their email alerts will keep going.</p>
<p class="text-sm text-slate-700">You can't undo this from the admin pages.</p>
<button type="submit" class="rounded bg-rose-700 px-3 py-1 text-xs font-semibold !text-white hover:bg-rose-600">Delete</button>
@else
<p class="!mt-0 text-sm text-slate-700">Email {{ $user->email }} a link to choose a new password? Their current password works until they do.</p>
<x-admin.button>Send email</x-admin.button>
@endif
</form>
</div>
