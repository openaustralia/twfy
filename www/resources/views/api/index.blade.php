@php
$pre = 'm-0 block overflow-x-auto whitespace-pre rounded-lg border-0 bg-slate-900 p-4 font-mono text-sm leading-relaxed text-slate-100';
$codeBlock = 'm-0 block overflow-x-auto break-all rounded-lg border border-solid border-slate-200 bg-slate-50 px-3 py-2.5 font-mono text-[15px] text-slate-900';
@endphp
<x-page>
<p class="!m-0 text-sm font-semibold uppercase tracking-wider text-teal-700">For developers</p>
<h1 class="!m-0 !mb-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">OpenAustralia API</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">Query our database of Representatives, Senators, electoral divisions and Hansard from your own code.</p>

@if ($error !== '')
<div role="alert" class="mb-6 rounded-lg border border-solid border-rose-300 bg-rose-50 px-4 py-3 text-[15px] font-semibold text-rose-800">{{ $error }}</div>
@endif

<div class="flex flex-col gap-6">
<x-card aria-labelledby="start-heading" class="!shadow-lg">
<h2 id="start-heading" class="!m-0 !mb-4 !block !p-0 text-xl font-bold text-slate-900">Get started</h2>
<ol class="!m-0 flex list-none flex-col gap-5 !p-0">
<li class="!ml-0 flex gap-4">
<span aria-hidden="true" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-700 text-base font-bold text-white">1</span>
<div class="min-w-0">
<p class="!m-0 !mb-3 text-base text-slate-800">Get an API key. You can have several, for example one for each project.</p>
<x-account.button variant="primary" href="/account/api-keys">
<x-icon path="M13 15.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0ZM11.4 11.6 21 2M15.5 7.5l2.3 2.3a1 1 0 0 0 1.4 0l2.1-2.1a1 1 0 0 0 0-1.4L19 4" size="18" />
{{ $signedIn ? 'Your API keys' : 'Get an API key' }}
</x-account.button>
</div>
</li>
<li class="!ml-0 flex gap-4">
<span aria-hidden="true" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-700 text-base font-bold text-white">2</span>
<div class="min-w-0 flex-1">
<p class="!m-0 !mb-3 text-base text-slate-800">Make a GET request to a function's address, with your key in an <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">Authorization: Bearer</code> header. <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">output</code> is optional and defaults to <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">js</code>, which is JSON.</p>
<code class="{{ $codeBlock }}">https://www.openaustralia.org.au/api/<em class="text-teal-800">function</em>?output=<em class="text-teal-800">output</em>&amp;<em class="text-teal-800">other_variables</em></code>
<p class="!m-0 !mb-2 !mt-5 text-sm font-semibold text-slate-700">With curl</p>
<pre class="{{ $pre }}">curl -H 'Authorization: Bearer <span class="text-teal-300">YOUR_KEY</span>' \
  'https://www.openaustralia.org.au/api/getSenators?state=Tasmania'</pre>
<p class="!m-0 !mb-2 !mt-5 text-sm font-semibold text-slate-700">With JavaScript, in Node.js 18 or later</p>
<pre class="{{ $pre }}">const response = await fetch('https://www.openaustralia.org.au/api/getSenators?state=Tasmania', {
  headers: { Authorization: 'Bearer <span class="text-teal-300">YOUR_KEY</span>' },
});
console.log(await response.json());</pre>
<p class="!m-0 !mt-2 text-sm text-slate-600">A web page on any site can fetch the API directly, but your key is then visible to anyone who looks. You can also put your key in the address as <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[13px]">key=</code>, or add <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[13px]">callback</code> for JSONP. If you send a key both ways, they must match.</p>
</div>
</li>
</ol>
<p class="!m-0 !mt-5 text-sm text-slate-600">This is version 1.0.0 of the API. If we change how a function works, we'll increase the version number and make it an argument, so you can keep using the old version.</p>
</x-card>

<section aria-labelledby="functions-heading">
<h2 id="functions-heading" class="!m-0 !mb-3 !block !p-0 text-xl font-bold text-slate-900">Functions</h2>
<ul class="!m-0 grid list-none gap-4 !p-0 sm:grid-cols-2 lg:grid-cols-3">
@foreach ($methods as $method => $details)
<li class="!ml-0 flex">
<a href="{{ WEBPATH }}api/docs/{{ $method }}" class="group flex w-full flex-col rounded-2xl border border-solid border-slate-200 bg-white p-5 !no-underline shadow-md hover:border-teal-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-700">
<span class="font-mono text-base font-semibold text-teal-800 group-hover:underline">{{ $method }}</span>
<span class="mt-1 text-[15px] leading-relaxed text-slate-600">{{ $details['help'] }}</span>
</a>
</li>
@endforeach
</ul>
</section>

<div class="flex flex-wrap items-stretch gap-6">
<x-card aria-labelledby="outputs-heading" class="flex-[1_1_420px]">
<h2 id="outputs-heading" class="!m-0 !mb-3 !block !p-0 text-xl font-bold text-slate-900">Outputs</h2>
<p class="!m-0 !mb-3 text-base text-slate-800">The <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">output</code> argument can be any of these.</p>
<dl class="!m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-3 text-base">
<dt class="font-mono font-semibold text-slate-900">js</dt>
<dd class="!m-0 text-slate-700">JSON. Give a function name in <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">callback</code> to get JSONP, which calls that function with the data.</dd>
<dt class="font-mono font-semibold text-slate-900">xml</dt>
<dd class="!m-0 text-slate-700">XML, with <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">result</code> as the root element.</dd>
<dt class="font-mono font-semibold text-slate-900">php</dt>
<dd class="!m-0 text-slate-700">Serialised PHP, for <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">unserialize()</code>.</dd>
<dt class="font-mono font-semibold text-slate-900">rabx</dt>
<dd class="!m-0 text-slate-700">"RPC over Anything But XML".</dd>
</dl>
</x-card>

<x-card aria-labelledby="errors-heading" class="flex-[1_1_420px]">
<h2 id="errors-heading" class="!m-0 !mb-3 !block !p-0 text-xl font-bold text-slate-900">Errors</h2>
<p class="!m-0 !mb-3 text-base text-slate-800">If the arguments are wrong or the request fails, you get an error string at the top level.</p>
<dl class="!m-0 grid grid-cols-[auto_1fr] gap-x-4 gap-y-3 text-base">
<dt class="font-mono font-semibold text-slate-900">js</dt>
<dd class="!m-0 min-w-0"><code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">{"error":"ERROR"}</code></dd>
<dt class="font-mono font-semibold text-slate-900">xml</dt>
<dd class="!m-0 min-w-0 break-all"><code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">&lt;result&gt;&lt;error&gt;ERROR&lt;/error&gt;&lt;/result&gt;</code></dd>
<dt class="font-mono font-semibold text-slate-900">php, rabx</dt>
<dd class="!m-0 text-slate-700">A serialised array with one entry, <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[15px]">error</code>.</dd>
</dl>
</x-card>
</div>

<x-card aria-labelledby="licensing-heading">
<h2 id="licensing-heading" class="!m-0 !mb-1 !block !p-0 text-xl font-bold text-slate-900">Licensing</h2>
<x-prose>
<p>Parliamentary material (what getDebates and getHansard return) is Copyright Commonwealth of Australia, and <a href="https://www.aph.gov.au/Help/Disclaimer_Privacy_Copyright#c">the Parliament provides it</a> under a <a href="http://creativecommons.org/licenses/by-nc-nd/3.0/au/">Creative Commons 3.0 Attribution-NonCommercial-NoDerivs</a> licence.</p>
<p>Our own data, such as the lists of Representatives, Senators and electoral divisions, is available under the <a href="http://creativecommons.org/licenses/by-sa/2.5/">Creative Commons Attribution-ShareAlike licence version 2.5</a>.</p>
@if ($states !== [])
<h3 class="!mx-0 !mb-2 !mt-8 !block !p-0 text-lg font-bold text-slate-900">State and territory parliaments</h3>
<dl class="!m-0 grid gap-x-6 gap-y-2 sm:grid-cols-[auto_1fr]">
@foreach ($states as $state)
<dt class="font-semibold text-slate-900">{{ $state->title() }}</dt>
{{-- @todo Add each parliament's licence. --}}
<dd class="!m-0 text-slate-600">Licence details to come.</dd>
@endforeach
</dl>
@endif
<p>Low volume, non-commercial use of the API is free. Please <a href="/contact">contact us</a> for commercial use, or before you use it on a large scale.</p>
</x-prose>
</x-card>

<x-card aria-labelledby="examples-heading">
<h2 id="examples-heading" class="!m-0 !mb-1 !block !p-0 text-xl font-bold text-slate-900">Examples</h2>
<x-prose>
<ul>
<li><a href="https://theyvoteforyou.org.au/">They Vote for You</a>, another OpenAustralia Foundation collection, finds the electoral division for a postcode with getDivisions (<a href="https://github.com/openaustralia/theyvoteforyou">source code</a>).</li>
<li><a href="https://opax.com.au">OPAX</a> loads its lists of Representatives and Senators with getRepresentatives and getSenators (<a href="https://github.com/jaketracey/opax">source code</a>).</li>
<li><a href="https://github.com/celsomilne/oa-tools">OA Tools</a> is an open source library, command-line tool and MCP server for researching how politicians vote and what they say, using OpenAustralia and They Vote for You.</li>
</ul>
<p>Made something with the API? <a href="/contact">Tell us</a> and we may list it here.</p>
</x-prose>
</x-card>
</div>
</x-page>
