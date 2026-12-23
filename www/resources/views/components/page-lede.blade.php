{{-- The sentence under a page's heading that says what the page is for. --}}
<p {{ $attributes->merge(['class' => '!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600']) }}>{{ $slot }}</p>
