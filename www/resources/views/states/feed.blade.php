{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- Each item's title and extract are already escaped for HTML, which is also safe as XML text. --}}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
<title>{{ $title }}</title>
<link>{{ $link }}</link>
<description>{{ $title }}</description>
<language>en-AU</language>
<atom:link href="{{ $self }}" rel="self" type="application/rss+xml"/>
@foreach ($items as $item)
<item>
<title>{!! $item['title'] !!}</title>
<link>{{ $item['link'] }}</link>
<guid isPermaLink="true">{{ $item['link'] }}</guid>
<pubDate>{{ $item['published'] }}</pubDate>
<description>{!! $item['extract'] !!}</description>
</item>
@endforeach
</channel>
</rss>
