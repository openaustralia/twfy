{{-- The link to a person's RSS feed, with a link that explains what that is. --}}
@props(['url', 'theme'])
<p class="!m-0 flex items-center gap-1.5 text-sm">
<a href="{{ $url }}" class="inline-flex min-h-[44px] items-center gap-1.5 {{ $theme->link }} !underline" title="XML version of this person's recent appearances">
<x-icon path="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16M5 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2z" />
RSS feed
</a>
<span>(<a href="{{ WEBPATH }}help/#rss" class="{{ $theme->link }} !underline" title="An explanation of what RSS feeds are for">?</a>)</span>
</p>
