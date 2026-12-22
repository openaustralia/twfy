{{--
The three feature cards: the visitor's Representative, the debates, and email alerts. The ! classes beat
layout.css's legacy a:link rule, which is more specific than a plain Tailwind class.
--}}
<section class="mx-4 mb-12 rounded-2xl bg-slate-50 px-4 py-10 md:mx-8 md:px-8">
    <div class="mx-auto grid max-w-5xl grid-cols-1 gap-6 md:grid-cols-3">
        <div class="rounded-2xl bg-white p-6 text-center shadow-md md:p-8">
            @include('front.feature-icon', ['emoji' => '👤'])
            @include('front.mp-card', ['block' => $mpBlock])
        </div>
        <a href="{{ $hansardUrl }}"
            class="block rounded-2xl bg-white p-6 text-center shadow-md !text-inherit !no-underline hover:shadow-lg md:p-8">
            @include('front.feature-icon', ['emoji' => '📜'])
            <h3 class="mb-2 text-lg font-semibold text-slate-900">Read the Debates</h3>
            <p class="text-slate-600">Access and search a library with the complete record of what's said in the
                House of Representatives and the Senate.</p>
        </a>
        <a href="{{ $emailAlertUrl }}"
            class="block rounded-2xl bg-white p-6 text-center shadow-md !text-inherit !no-underline hover:shadow-lg md:p-8">
            @include('front.feature-icon', ['emoji' => '✉️'])
            <h3 class="mb-2 text-lg font-semibold text-slate-900">Get Free Email Alerts</h3>
            <p class="text-slate-600">{{ $emailAlertText }}</p>
        </a>
    </div>
</section>
