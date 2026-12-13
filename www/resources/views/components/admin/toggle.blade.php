{{-- A switch that is a real checkbox, so it works from the keyboard and with a screen reader. --}}
@props(['name', 'label', 'checked' => false])
<label class="flex items-center gap-3 cursor-pointer">
<input type="checkbox" role="switch" class="peer sr-only" name="{{ $name }}" value="on" @checked($checked)>
<span class="relative h-6 w-11 shrink-0 rounded-full bg-slate-400 transition-colors peer-checked:bg-teal-700 peer-focus-visible:ring-2 peer-focus-visible:ring-teal-700 peer-focus-visible:ring-offset-2 after:absolute after:content-[''] after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-5" aria-hidden="true"></span>
<span>{{ $label }}</span>
</label>
