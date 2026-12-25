{{-- A help page: the page heading, then its words in a white card on the pale band. --}}
@props(['title'])
<x-page>
<x-page-title class="!mb-6">{{ $title }}</x-page-title>
<x-card class="max-w-3xl">
<x-prose>{{ $slot }}</x-prose>
</x-card>
</x-page>
