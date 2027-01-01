{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- A member's recent speeches: $name and $url are the member's, $site is the start of every address and $rows come from HANSARDLIST. --}}
<rdf:RDF
  xmlns:dc="http://purl.org/dc/elements/1.1/"
  xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"
  xmlns="http://purl.org/rss/1.0/"
  xmlns:content="http://purl.org/rss/1.0/modules/content/">
<channel rdf:about="{{ $site . $url }}">
<title>{{ $name }}'s recent appearances (OpenAustralia.org)</title>
<link>{{ $site . $url }}</link>
<description></description>
<dc:language>en-au</dc:language>
<dc:creator>OpenAustralia.org</dc:creator>
<dc:date>{{ gmdate('c') }}</dc:date>
<items>
<rdf:Seq>
@foreach ($rows as $row)
<rdf:li rdf:resource="{{ $site . html_entity_decode($row['listurl']) }}" />
@endforeach
</rdf:Seq>
</items>
</channel>
@foreach ($rows as $row)
<item rdf:about="{{ $site . html_entity_decode($row['listurl']) }}">
{{-- The link is to one speech, and the title is the heading it is under. --}}
<title>{{ \OpenAustralia\TWFY\Support\StoredText::plain($row['parent']['body']) }}</title>
<link>{{ $site . html_entity_decode($row['listurl']) }}</link>
<description>{{ \Illuminate\Support\Str::limit(\OpenAustralia\TWFY\Support\StoredText::plain($row['body']), 200) }}</description>
<content:encoded>{{ $row['body'] }}</content:encoded>
{{-- A sitting that runs past midnight has times such as 24:30:00, which Carbon carries into the next day. --}}
<dc:date>{{ \Illuminate\Support\Carbon::parse($row['hdate'], 'UTC')->setTimeFromTimeString($row['htime'] ?: '00:00:00')->toIso8601String() }}</dc:date>
</item>
@endforeach
</rdf:RDF>
