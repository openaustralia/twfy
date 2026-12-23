{{-- The form's problems, each linking to its field, shown before the form. --}}
@if ($errors->any())
@php $fields = $errors->keys(); @endphp
<div role="alert" aria-labelledby="error-summary-title" class="mb-6 box-border max-w-[720px] rounded-xl border-2 border-solid border-rose-700 bg-rose-50 px-5 py-4">
<h2 id="error-summary-title" class="!m-0 !mb-2 !block !p-0 text-lg font-bold text-slate-900">Please fix {{ count($fields) === 1 ? 'this problem' : 'these ' . count($fields) . ' problems' }}</h2>
<ul class="!m-0 !pl-5 text-[15px] leading-loose">
@foreach ($fields as $name)
<li><a href="#{{ $name }}" class="font-semibold !text-rose-800">{{ $errors->first($name) }}</a></li>
@endforeach
</ul>
</div>
@endif
