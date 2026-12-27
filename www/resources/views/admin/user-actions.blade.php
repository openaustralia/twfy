{{-- The three dots menu on a row of the users list. Its links open in the dialog, or as pages without JavaScript. --}}
<button type="button" popovertarget="user-actions-{{ $user['id'] }}" aria-label="Actions for {{ $user['name'] }}" class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent p-0 text-slate-600 hover:bg-slate-100 hover:text-slate-900">
<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><circle cx="3" cy="8" r="1.5"/><circle cx="8" cy="8" r="1.5"/><circle cx="13" cy="8" r="1.5"/></svg>
</button>
<div id="user-actions-{{ $user['id'] }}" popover data-actions class="w-44 rounded-lg border-0 bg-white p-2 text-left shadow-lg ring-1 ring-slate-200">
@foreach ($user['actions'] as $action)
<a href="{{ $action['url'] }}" data-dialog="{{ $action['title'] }}" class="flex items-center gap-3 rounded-md px-3 py-2 text-sm !no-underline hover:bg-slate-100 {{ $action['danger'] ? '!text-rose-700' : '!text-slate-800' }}"><x-admin.icon :name="$action['icon']" :size="18" />{{ $action['label'] }}</a>
@endforeach
</div>
