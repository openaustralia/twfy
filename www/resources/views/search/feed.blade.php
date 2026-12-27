{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- Each description holds HTML, escaped once here, as RSS expects. --}}
<rss version="2.0" xmlns:openSearch="http://a9.com/-/spec/opensearchrss/1.0/">
<channel>
<title>Search: {{ $short }} (OpenAustralia.org)</title>
<link>{{ $link }}</link>
<description>Search results for {{ $short }} at OpenAustralia.org</description>
<language>en-AU</language>
<copyright>Parliamentary Copyright.</copyright>
<openSearch:totalResults>{{ $total }}</openSearch:totalResults>
@if ($total > 0)
<openSearch:startIndex>{{ $start }}</openSearch:startIndex>
@endif
<openSearch:itemsPerPage>{{ $perPage }}</openSearch:itemsPerPage>
@foreach ($items as $item)
<item>
<title>{{ $item['title'] }}</title>
<link>{{ $item['link'] }}</link>
<guid>{{ $item['link'] }}</guid>
<description>{{ $item['description'] }}</description>
</item>
@endforeach
</channel>
</rss>
