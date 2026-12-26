{{-- Whether someone wants our news by email. $value is '1' or '0'. --}}
@props(['value' => '0'])
<fieldset class="m-0 min-w-0 border-0 border-t border-solid border-slate-200 p-0 pt-6">
<legend class="float-left mb-1 w-full p-0 text-xl font-bold text-slate-900">News from us</legend>
<p class="clear-both !m-0 !mb-2 text-[15px] leading-relaxed text-slate-700">Do you want occasional emails about what's new on OpenAustralia.org.au? These are separate from your alerts.</p>
@error('news')
<p id="news-error" class="!m-0 mb-1 text-[15px] font-semibold text-rose-700"><span class="sr-only">Error: </span>{{ $message }}</p>
@enderror
<div class="flex flex-wrap gap-x-6 gap-y-2">
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input id="news" type="radio" name="news" value="1" @checked(old('news', $value) === '1') class="m-0 h-[22px] w-[22px] accent-teal-700">Yes, email me</label>
<label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-base text-slate-900"><input type="radio" name="news" value="0" @checked(old('news', $value) === '0') class="m-0 h-[22px] w-[22px] accent-teal-700">No thanks</label>
</div>
</fieldset>
