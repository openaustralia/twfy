{{-- A page's main heading. Pass the space below it as a class, such as !mb-2. --}}
<h1 {{ $attributes->merge(['class' => '!m-0 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900']) }}>{{ $slot }}</h1>
