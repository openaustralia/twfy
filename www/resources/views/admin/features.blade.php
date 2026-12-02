<x-admin.heading>Features</x-admin.heading>
<x-admin.breadcrumbs :trail="[['Admin', '/admin/'], ['Features', null]]" />
<x-admin.note class="max-w-3xl mb-4">A feature that is not ready for everyone is off until it is switched on. The site's setting applies to everyone, signed in or not. A person's own setting wins over it until it is removed. {{ $can_edit ? '' : 'Only a Superuser can change features.' }}</x-admin.note>
@if ($result)
<p role="status" class="rounded px-3 py-2 text-sm {{ $result['good'] ? 'bg-teal-100 text-teal-800' : 'bg-rose-100 text-rose-800' }}">{{ $result['text'] }}</p>
@endif

<x-admin.heading>The whole site</x-admin.heading>
<x-admin.table :headings="['Feature', 'Setting']" empty="There are no features.">
@foreach ($features as $feature)
<x-admin.row>
<x-admin.cell>{{ $feature['label'] }}</x-admin.cell>
<x-admin.cell>
@if ($can_edit)
<form method="post" action="{{ $form_url }}" class="flex items-center gap-3 !m-0">
<input type="hidden" name="action" value="site">
<input type="hidden" name="feature" value="{{ $feature['name'] }}">
<input type="hidden" name="token" value="{{ $token }}">
<x-admin.toggle name="state" :label="$feature['on'] ? 'On for everyone' : 'Off'" :checked="$feature['on']" />
<button type="submit" class="rounded bg-teal-700 px-3 py-1 text-xs font-semibold !text-white hover:bg-teal-600">Save</button>
</form>
@else
<x-admin.pill :colours="$feature['on'] ? 'bg-teal-100 text-teal-800' : 'bg-slate-100 text-slate-700'">{{ $feature['on'] ? 'On' : 'Off' }}</x-admin.pill>
@endif
</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>

<x-admin.heading>People with their own setting</x-admin.heading>
@if ($can_edit)
<form method="post" action="{{ $form_url }}" class="flex flex-wrap items-end gap-3 mb-4">
<input type="hidden" name="action" value="override">
<input type="hidden" name="token" value="{{ $token }}">
<label class="text-sm font-semibold">Email address<br>
<input type="email" name="email" required class="rounded border border-solid border-slate-300 bg-white px-2 py-1 text-sm font-normal">
</label>
<label class="text-sm font-semibold">Feature<br>
<select name="feature" class="rounded border border-solid border-slate-300 bg-white px-2 py-1 text-sm font-normal">
@foreach ($features as $feature)
<option value="{{ $feature['name'] }}">{{ $feature['label'] }}</option>
@endforeach
</select>
</label>
<label class="text-sm font-semibold">Setting<br>
<select name="state" class="rounded border border-solid border-slate-300 bg-white px-2 py-1 text-sm font-normal">
<option value="on">On</option>
<option value="off">Off</option>
</select>
</label>
<button type="submit" class="rounded bg-teal-700 px-3 py-1.5 text-sm font-semibold !text-white hover:bg-teal-600">Set for this person</button>
</form>
@endif
<x-admin.table :headings="['Name', 'Email', 'Feature', 'Setting', '']" empty="Nobody has their own setting.">
@foreach ($overrides as $override)
<x-admin.row>
<x-admin.cell><x-admin.link :href="$override['url']">{{ $override['name'] }}</x-admin.link></x-admin.cell>
<x-admin.cell>{{ $override['email'] }}</x-admin.cell>
<x-admin.cell>{{ $override['label'] }}</x-admin.cell>
<x-admin.cell><x-admin.pill :colours="$override['on'] ? 'bg-teal-100 text-teal-800' : 'bg-rose-100 text-rose-800'">{{ $override['on'] ? 'On' : 'Off' }}</x-admin.pill></x-admin.cell>
<x-admin.cell>
@if ($can_edit)
<form method="post" action="{{ $form_url }}" class="!m-0">
<input type="hidden" name="action" value="remove">
<input type="hidden" name="user_id" value="{{ $override['id'] }}">
<input type="hidden" name="feature" value="{{ $override['feature'] }}">
<input type="hidden" name="token" value="{{ $token }}">
<button type="submit" class="rounded border border-solid border-slate-300 bg-white px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Remove</button>
</form>
@endif
</x-admin.cell>
</x-admin.row>
@endforeach
</x-admin.table>
