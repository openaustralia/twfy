@php
$pre = 'm-0 block max-h-[480px] overflow-auto whitespace-pre rounded-lg border-0 bg-slate-900 p-4 font-mono text-sm leading-relaxed text-slate-100';
@endphp
<x-page>
<x-account.link href="{{ WEBPATH }}api/" class="inline-flex min-h-[44px] items-center gap-1.5 text-[15px] font-semibold">
<x-icon path="M15 18l-6-6 6-6" size="16" />
Back to the API
</x-account.link>
<p class="!m-0 !mt-2 text-sm font-semibold uppercase tracking-wider text-teal-700">API function</p>
<h1 class="!m-0 !mb-2 !block !p-0 font-mono text-[clamp(26px,4vw,34px)] font-bold !leading-tight text-slate-900">{{ $method }}</h1>
<p class="!m-0 !mb-4 max-w-[640px] text-lg leading-relaxed text-slate-600">{{ $methods[$method]['help'] }}</p>
<code class="mb-6 block break-all rounded-lg border border-solid border-slate-200 bg-white px-3 py-2.5 font-mono text-[15px] text-slate-900">https://www.openaustralia.org.au/api/{{ $method }}</code>

<div class="flex flex-wrap items-start gap-6">
<div class="flex min-w-0 flex-[999_1_600px] flex-col gap-6">
<x-card aria-labelledby="docs-heading" class="!shadow-lg">
<h2 id="docs-heading" class="sr-only">How to use {{ $method }}</h2>
<x-prose class="[&_big]:!text-lg [&_big]:!text-slate-900 [&_h4]:!mx-0 [&_h4]:!mb-2 [&_h4]:!mt-8 [&_h4]:!block [&_h4]:!border-0 [&_h4]:!bg-transparent [&_h4]:!p-0 [&_h4]:!text-lg [&_h4]:!font-bold [&_h4]:!text-slate-900 [&_dl]:!my-4 [&_dl]:!p-0 [&_dt]:!mt-4 [&_dt]:!font-mono [&_dt]:!text-[15px] [&_dt]:!font-semibold [&_dt]:!text-slate-900 [&_dd]:!m-0 [&_dd]:!mt-1 [&_dd]:!text-slate-700 [&_kbd]:rounded [&_kbd]:bg-slate-100 [&_kbd]:px-1.5 [&_kbd]:py-0.5 [&_kbd]:font-mono [&_kbd]:text-[15px] [&_kbd]:text-slate-900 [&_pre]:!my-4 [&_pre]:max-h-[480px] [&_pre]:overflow-auto [&_pre]:rounded-lg [&_pre]:!border-0 [&_pre]:!bg-slate-900 [&_pre]:p-4 [&_pre]:font-mono [&_pre]:!text-sm [&_pre]:leading-relaxed [&_pre]:!text-slate-100">
{!! $docs !!}
</x-prose>
</x-card>

<x-card aria-labelledby="explorer-heading">
<h2 id="explorer-heading" class="!m-0 !mb-1 !block !p-0 text-xl font-bold text-slate-900">Try it</h2>
<p class="!m-0 !mb-5 text-[15px] leading-relaxed text-slate-600">Call {{ $method }} from here, without writing any code. Leave out what you don't need.</p>
<form method="get" action="?#output" class="flex flex-col gap-5">
<div class="grid gap-4 sm:grid-cols-2">
@foreach ($values as $parameter => $value)
<div class="flex flex-col gap-1">
<label for="param-{{ $parameter }}" class="font-mono text-[15px] font-semibold text-slate-900">{{ $parameter }}</label>
<input id="param-{{ $parameter }}" type="text" name="{{ $parameter }}" value="{{ $value }}" class="box-border min-h-[44px] w-full rounded border border-solid border-slate-500 bg-white px-3 py-2 text-base text-slate-900 focus:outline focus:outline-2 focus:outline-teal-700">
</div>
@endforeach
</div>
<fieldset class="m-0 min-w-0 border-0 p-0">
<legend class="mb-1 p-0 text-base font-bold text-slate-900">Output</legend>
<div class="flex flex-wrap gap-x-6 gap-y-1">
@foreach (['js' => 'JSON', 'xml' => 'XML', 'php' => 'Serialised PHP', 'rabx' => 'RABX'] as $value => $label)
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input type="radio" name="output" value="{{ $value }}" @checked($output === $value) class="m-0 h-[22px] w-[22px] accent-teal-700">{{ $label }}</label>
@endforeach
</div>
</fieldset>
<div>
<x-account.button variant="primary">Call {{ $method }}</x-account.button>
</div>
</form>

@if ($explorer !== '')
<div id="output" class="mt-8 border-0 border-t border-solid border-slate-200 pt-6">
<h3 class="!m-0 !mb-2 !block !p-0 text-lg font-bold text-slate-900">What came back</h3>
<p class="!m-0 !mb-2 text-sm font-semibold text-slate-700">Address, with your own key added</p>
<code class="mb-4 block select-all break-all rounded-lg border border-solid border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-[15px] text-slate-900">{{ $explorerUrl }}&amp;key=<em class="text-teal-800">key</em></code>
<pre class="{{ $pre }}">{{ $explorer }}</pre>
</div>
@endif
</x-card>
</div>

<nav aria-labelledby="functions-heading" class="min-w-0 flex-[1_1_260px]">
<x-card>
<h2 id="functions-heading" class="!m-0 !mb-3 !block !p-0 text-lg font-bold text-slate-900">Functions</h2>
<ul class="!m-0 flex list-none flex-col gap-1 !p-0">
@foreach ($methods as $name => $details)
<li class="!ml-0">
@if ($name === $method)
<span aria-current="page" class="block rounded-lg bg-teal-50 px-3 py-2 font-mono text-[15px] font-semibold text-teal-900">{{ $name }}</span>
@else
<a href="{{ WEBPATH }}api/docs/{{ $name }}" class="block rounded-lg px-3 py-2 font-mono text-[15px] font-semibold !text-teal-800 !no-underline hover:bg-slate-50 hover:!underline">{{ $name }}</a>
@endif
</li>
@endforeach
</ul>
</x-card>
</nav>
</div>
</x-page>
