{{-- The alert email. Mail apps drop most CSS, so the layout is tables with inline styles, and Outlook ignores the rounded corners. --}}
@php
$dark = ['1' => '#134e4a', '2' => '#4c0519'];
$strong = ['1' => '#0f766e', '2' => '#881337'];
$pale = ['1' => '#99f6e4', '2' => '#fecdd3'];
$font = "font-family:Verdana,Arial,Geneva,sans-serif;";
@endphp
<!DOCTYPE html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
<style>
@media (max-width: 600px) {
.stack { display: block !important; width: auto !important; text-align: left !important; }
.under { padding-top: 0 !important; border-top: 0 !important; }
.pad { padding-left: 16px !important; padding-right: 16px !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;{{ $font }}color:#0f172a;font-size:16px;line-height:1.6">
<div style="display:none;max-height:0;overflow:hidden">{{ $count === 1 ? 'Your alert' : "$count of your alerts" }} found new speeches in Hansard.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f5f9"><tr><td align="center" style="padding:16px 8px">
<!--[if mso]><table role="presentation" width="720" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<div role="article" aria-label="Your OpenAustralia.org.au alerts" style="max-width:720px;margin:0 auto;text-align:left">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;{{ $font }}">
<tr><td class="pad" bgcolor="#ffffff" style="padding:20px 24px;border-radius:12px 12px 0 0">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="{{ $font }}"><tr>
<td class="stack"><img src="{{ $logo }}" alt="OpenAustralia.org.au" width="213" height="26" style="display:block;border:0;font-weight:700;color:#0f172a"></td>
<td class="stack" align="right" style="font-size:14px;color:#475569">{{ $date->format('j F Y') }}</td>
</tr></table>
</td></tr>
<tr><td class="pad" bgcolor="#26343b" style="padding:24px;border-radius:0 0 12px 12px;color:#e2e8f0">
<h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;color:#ffffff">{{ $count === 1 ? 'Your alert' : 'Your alerts' }} found new speeches</h1>
<p style="margin:0;font-size:16px;color:#e2e8f0">Here's what was said in Parliament about the people and words you follow. Every speech links to the full record in Hansard.</p>
</td></tr>
</table>

@if ($count > 1)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;border-collapse:separate;{{ $font }}"><tr><td class="pad" bgcolor="#ffffff" style="padding:20px 24px;border-radius:12px">
<h2 style="margin:0 0 8px;font-size:16px">In this email</h2>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="{{ $font }}">
@foreach ($sections as $section)
<tr>
<td class="stack" valign="top" style="padding:10px 12px 4px 0;border-top:1px solid #e2e8f0;font-size:16px"><a href="#{{ $section->id() }}" style="font-weight:600;color:#115e59">{{ $section->label() }}</a></td>
<td class="stack under" valign="top" align="right" style="padding:10px 0;border-top:1px solid #e2e8f0;font-size:14px;color:#475569">{{ $section->summary() }}</td>
</tr>
@endforeach
</table>
@if ($others)
<h3 style="margin:16px 0 4px;font-size:16px">Your other alerts</h3>
<p style="margin:0 0 8px;font-size:14px;color:#475569">These found new speeches too, but there wasn't room for them here. Each link shows them on OpenAustralia.org.au.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="{{ $font }}">
@foreach ($others as $section)
<tr>
<td class="stack" valign="top" style="padding:10px 12px 4px 0;border-top:1px solid #e2e8f0;font-size:16px"><a href="{{ $section->searchUrl() }}" style="font-weight:600;color:#115e59">{{ $section->label() }}</a></td>
<td class="stack under" valign="top" align="right" style="padding:10px 0;border-top:1px solid #e2e8f0;font-size:14px;color:#475569">{{ $section->summary() }}<br><a href="{{ $section->stopUrl() }}" style="color:#334155">Stop alerts about {{ $section->label() }}</a></td>
</tr>
@endforeach
</table>
@endif
</td></tr></table>
@endif

@foreach ($sections as $section)
@php
$house = $section->house()?->value;
$photo = $section->photo();
@endphp
<table role="presentation" id="{{ $section->id() }}" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;border-collapse:separate;border:1px solid #e2e8f0;border-radius:12px;{{ $font }}">
<tr><td class="pad" bgcolor="{{ $dark[$house] ?? '#26343b' }}" style="padding:20px 24px;border-radius:11px 11px 0 0;color:#ffffff">
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="{{ $font }}"><tr>
@if ($photo)
<td valign="middle" width="70" style="padding-right:20px"><img src="{{ $photo }}" alt="" width="70" style="display:block;width:70px;height:auto;border:3px solid {{ $pale[$house] ?? '#cbd5e1' }};border-radius:12px"></td>
@endif
<td valign="middle" style="color:#ffffff">
@if ($section->house())
<span style="display:inline-block;padding:2px 12px;border-radius:14px;background-color:{{ $strong[$house] }};border:1px solid {{ $pale[$house] }};color:#ffffff;font-size:14px;font-weight:700">{{ $section->house()->title() }}</span>
@elseif (! $section->isPerson())
<p style="margin:0;font-size:14px;font-weight:700;color:#cbd5e1">Word or phrase</p>
@endif
<h2 style="margin:6px 0 2px;font-size:24px;line-height:1.25;color:#ffffff">{{ $section->title() }}</h2>
@if ($section->role() !== '')
<p style="margin:0;font-size:15px;font-weight:600;color:#ffffff">{{ $section->role() }}</p>
@endif
@if ($section->isPerson() && $section->words !== '')
<p style="margin:10px 0 0;font-size:16px;font-weight:700;color:#ffffff">Mentioning {{ $section->words }}</p>
@endif
<p style="margin:4px 0 0;font-size:14px;color:{{ $pale[$house] ?? '#cbd5e1' }}">{{ $section->summary() }}</p>
</td>
</tr></table>
</td></tr>
@foreach ($section->speeches() as $speech)
<tr><td class="pad" bgcolor="#ffffff" style="padding:16px 24px;border-bottom:1px solid #e2e8f0">
<p style="margin:0;font-size:13px;color:#475569">@if ($speech['showHouse'])<span style="display:inline-block;margin-right:8px;padding:2px 12px;border-radius:14px;background-color:{{ $strong[$speech['house']->value] }};color:#ffffff;font-size:14px;font-weight:600">{{ $speech['house']->title() }}</span> @endif{{ $speech['date']->format('j F Y') }}@if ($speech['debate'] !== '') · <span style="font-weight:600;font-size:14px;color:#0f766e">{{ $speech['debate'] }}</span>@endif</p>
<h3 style="margin:6px 0 8px;font-size:18px;line-height:1.35"><a href="{{ $speech['url'] }}" style="color:#0f172a">{{ $speech['title'] }}</a></h3>
@if ($speech['text'] !== '')
<p style="margin:0;padding-left:16px;border-left:3px solid #e2e8f0;font-size:16px;line-height:1.7;color:#1e293b">@if ($speech['speaker'] !== '')<strong style="color:#0f172a">{{ $speech['speaker'] }}</strong>@if ($speech['role'] !== '') <span style="color:#475569">({{ $speech['role'] }})</span>@endif<strong style="color:#0f172a">:</strong> @endif{{ $speech['html'] }}</p>
@endif
</td></tr>
@endforeach
<tr><td class="pad" bgcolor="#f8fafc" style="padding:16px 24px 12px;border-radius:0 0 11px 11px">
@foreach ($section->more() as $more)
<table role="presentation" align="left" cellpadding="0" cellspacing="0" border="0" style="margin:0 12px 8px 0;border-collapse:separate;{{ $font }}"><tr><td bgcolor="{{ $strong[$more['house']->value] }}" style="border-radius:4px;padding:12px 20px"><a href="{{ $more['url'] }}" style="color:#ffffff;text-decoration:none;font-weight:600;font-size:15px">{{ $more['label'] }}</a></td></tr></table>
@endforeach
<p style="margin:0;clear:both;font-size:14px"><a href="{{ $section->stopUrl() }}" style="color:#334155">Stop alerts about {{ $section->label() }}</a></p>
</td></tr>
</table>
@endforeach

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:32px;border-collapse:separate;{{ $font }}"><tr><td class="pad" align="center" bgcolor="#ffffff" style="padding:24px;border-radius:12px">
<h2 style="margin:0 0 6px;font-size:18px">Want to change what you get?</h2>
<p style="margin:0 0 16px;font-size:15px;color:#334155">{{ $registered ? 'Add, change or stop your alerts on your account page.' : "Join OpenAustralia.org.au to add, change or stop your alerts in one place. It's free." }}</p>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;{{ $font }}"><tr><td bgcolor="#0f766e" style="border-radius:4px;padding:12px 24px"><a href="{{ $accountUrl }}" style="color:#ffffff;text-decoration:none;font-weight:600;font-size:16px">{{ $registered ? 'Manage your alerts' : 'Join OpenAustralia.org.au' }}</a></td></tr></table>
</td></tr></table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;border-collapse:separate;{{ $font }}"><tr><td class="pad" bgcolor="#ffffff" style="padding:24px;border-radius:12px;font-size:15px;color:#475569">
<h2 style="margin:0 0 12px;font-size:16px;color:#0f172a">Other collections from the OpenAustralia Foundation</h2>
<p style="margin:0 0 12px"><a href="https://www.planningalerts.org.au" style="font-weight:600;color:#115e59">Planning Alerts</a><br>Find out what's being built and knocked down near you.</p>
<p style="margin:0 0 12px"><a href="https://www.righttoknow.org.au" style="font-weight:600;color:#115e59">Right to Know</a><br>Make Freedom of Information requests, publicly archived.</p>
<p style="margin:0 0 12px"><a href="https://theyvoteforyou.org.au" style="font-weight:600;color:#115e59">They Vote for You</a><br>How your MP votes in Federal Parliament.</p>
<p style="margin:0"><a href="https://morph.io" style="font-weight:600;color:#115e59">morph.io</a><br>Web scraping, for developers.</p>
</td></tr></table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:32px;border-collapse:separate;{{ $font }}"><tr><td class="pad" bgcolor="#26343b" style="padding:32px 24px;border-radius:12px;font-size:14px;line-height:1.6;color:#e2e8f0">
<p style="margin:0 0 12px;font-size:15px;color:#ffffff">If you'd like to keep OpenAustralia.org.au running, you can make a donation to the OpenAustralia Foundation. Donations are not tax deductible.</p>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;{{ $font }}"><tr><td bgcolor="#ffffff" style="border-radius:4px;padding:10px 20px"><a href="https://donate.oaf.org.au" style="color:#115e59;text-decoration:none;font-weight:700;font-size:15px">Donate <span aria-hidden="true">❤️</span></a></td></tr></table>
<p style="margin:24px 0 12px;padding-top:24px;border-top:1px solid #475569">You're getting this email because you set up alerts on OpenAustralia.org.au. <a href="{{ $unsubscribeUrl }}" style="color:#5eead4">Unsubscribe from all alerts</a>.</p>
{{-- Governed wording, the same as in layout/footer.blade.php. Changing it needs CEO sign-off. --}}
<p style="margin:0 0 12px">OpenAustralia Foundation is a public digital online library and a registered charity in Australia - company limited by guarantee. ABN&nbsp;24&nbsp;138&nbsp;089&nbsp;942.</p>
<p style="margin:0;color:#cbd5e1">OpenAustralia Foundation acknowledges the traditional Owners of Country throughout Australia and acknowledges their continuing connection to land, waters and community. We pay our respects to the people, the cultures and the Elders past and present.</p>
</td></tr></table>

</div>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
