{{-- What a change came to, as [text, good], or nothing when no change was made. --}}
@props(['result'])
@if ($result)
<output {{ $attributes->merge(['class' => 'block rounded px-3 py-2 text-sm ' . ($result['good'] ? 'bg-teal-100 text-teal-800' : 'bg-rose-100 text-rose-800')]) }}>{{ $result['text'] }}</output>
@endif
