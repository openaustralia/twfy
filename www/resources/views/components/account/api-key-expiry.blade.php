{{-- When a key expires, or that it has, or that it never does. --}}
@props(['apiKey'])
@php $expiry = $apiKey->expiry(); @endphp
@if ($expiry === null)
<span {{ $attributes }}>Never expires</span>
@elseif ($apiKey->isExpired())
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 font-semibold text-rose-800']) }}>Expired on <time datetime="{{ $expiry->toDateString() }}" class="ml-1">{{ $expiry->format('j F Y') }}</time></span>
@else
<span {{ $attributes }}>Expires on <time datetime="{{ $expiry->toDateString() }}">{{ $expiry->format('j F Y') }}</time></span>
@endif
