<x-admin.heading>Users and their roles</x-admin.heading>
<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Users', null]]" />
<div class="mb-4"><x-admin.filters :choices="$filters" /></div>
<div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
<span class="font-semibold text-slate-500">Email domain</span>
<x-admin.filters :choices="$domain_filters" />
</div>
<x-admin.note class="max-w-3xl">Administrators and Superusers can open the admin pages, and Moderators can moderate comments.@unless ($can_edit) Only a Superuser can change roles.@endunless</x-admin.note>
<x-admin.status :result="$result" />
<x-admin.table :headings="['Name', 'Email', 'Email domain', 'Role', 'Account', ...($can_edit ? [''] : [])]" :empty="$role === '' ? 'There are no users.' : 'No users have this role.'">
@foreach ($users as $user)
<x-admin.row class="odd:bg-white">
<x-admin.cell><x-admin.link :href="$user['url']">{{ $user['name'] }}</x-admin.link></x-admin.cell>
<x-admin.cell>{{ $user['email'] }}</x-admin.cell>
<x-admin.cell>{{ $user['domain'] }}</x-admin.cell>
<x-admin.cell>
<x-admin.role :role="$user['role']" />@if ($user['is_you']) <span class="text-xs text-slate-500">(you)</span>@endif
</x-admin.cell>
<x-admin.cell>{{ $user['account'] }}</x-admin.cell>
@if ($can_edit)
<x-admin.cell class="sticky right-0 bg-inherit text-right">@include('admin.user-actions')</x-admin.cell>
@endif
</x-admin.row>
@endforeach
</x-admin.table>
@if ($pages > 1)
<nav aria-label="Pages of users" class="flex items-center justify-between gap-6 mt-4 text-sm font-semibold">
@if ($previous_url)<x-admin.link :href="$previous_url">&larr; Previous</x-admin.link>@else<span></span>@endif
<span class="text-slate-500">Page {{ $page }} of {{ $pages }}</span>
@if ($next_url)<x-admin.link :href="$next_url">Next &rarr;</x-admin.link>@else<span></span>@endif
</nav>
@endif

<x-admin.heading>Recent role changes</x-admin.heading>
<x-admin.table :headings="['When (UTC)', 'User', 'Role', 'Changed by']" empty="No roles have been changed here yet.">
@foreach ($changes as $change)
<x-admin.row>
<x-admin.cell>{{ $change['when'] }}</x-admin.cell>
<x-admin.cell>@if ($change['user'])<x-admin.link :href="$change['user']['url']">{{ $change['user']['name'] }}</x-admin.link>@else Unknown user @endif</x-admin.cell>
<x-admin.cell><x-admin.role :role="$change['from']" /> &rarr; <x-admin.role :role="$change['to']" /></x-admin.cell>
<x-admin.cell>@if ($change['by'])<x-admin.link :href="$change['by']['url']">{{ $change['by']['name'] }}</x-admin.link>@else Unknown user @endif</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>
@if ($can_edit)
@include('admin.user-dialog')
@endif
