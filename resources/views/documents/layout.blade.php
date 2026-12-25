{{--
    The layout of every PDF document (DES-0009 "PDF documents"). A document's
    view extends `$layout` and fills the `content` section. Variables come from
    App\Modules\Platform\Actions\RenderDocument.

    dompdf knows no flexbox or grid: place things with tables. Nothing is
    loaded from outside, so images must be embedded.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ trim($title.' '.$number) }}</title>
<style>
@page { margin: 48px 52px 76px; }
* { box-sizing: border-box; }
body { margin: 0; font-family: "DejaVu Sans", sans-serif; font-size: 9pt; line-height: 1.35; color: #18181b; }
table { width: 100%; border-collapse: collapse; }
td, th { padding: 0; vertical-align: top; text-align: left; font-weight: normal; }
h1 { margin: 0; font-size: 17pt; line-height: 1.2; }
h2 { margin: 18px 0 6px; font-size: 10pt; }
p { margin: 0 0 6px; }

.muted { color: #52525b; }
.right { text-align: right; }
.nowrap { white-space: nowrap; }
.text { white-space: pre-line; }

.header { margin-bottom: 18px; }
.header td { width: 50%; padding-bottom: 14px; border-bottom: 3px solid {{ $primaryColour }}; }
.brand-name { font-size: 15pt; font-weight: bold; }
.seller { font-size: 8pt; }
.heading { margin-bottom: 16px; }

.footer { position: fixed; left: 0; right: 60px; bottom: -48px; height: 38px; font-size: 7pt; line-height: 1.3; }

.lines { margin: 16px 0; }
.lines th { padding: 6px 8px; background-color: {{ $primaryColour }}; color: {{ $primaryForeground }}; font-size: 8pt; font-weight: bold; }
.lines td { padding: 7px 8px; border-bottom: 1px solid #e4e4e7; }
.lines tr { page-break-inside: avoid; }
.lines .right { text-align: right; }

.totals { width: 46%; margin-left: 54%; page-break-inside: avoid; }
.totals td { padding: 4px 8px; }
.totals .total td { border-top: 2px solid {{ $primaryColour }}; font-size: 11pt; font-weight: bold; }

.details td { padding: 2px 0; }
.details .label { width: 32%; padding-right: 12px; color: #52525b; }
</style>
</head>
<body>
@if ($footerText !== null)
<div class="footer muted text">{{ $footerText }}</div>
@endif

<table class="header">
<tr>
<td>
@if ($logo !== null)
<img src="{{ $logo['src'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $seller->name }}">
@else
<div class="brand-name">{{ $seller->name }}</div>
@endif
</td>
<td class="seller right">
@if ($logo !== null)
<strong>{{ $seller->name }}</strong><br>
@endif
@if ($seller->legalName() !== null)
{{ $seller->legalName() }}<br>
@endif
@foreach ($seller->identifiers() as $identifier)
{{ $identifier['label'] }}: {{ $identifier['value'] }}<br>
@endforeach
@foreach ($seller->addressLines($locale) as $line)
{{ $line }}<br>
@endforeach
@foreach ($seller->contactLines() as $line)
{{ $line }}<br>
@endforeach
</td>
</tr>
</table>

<div class="heading">
<h1>{{ $title }}</h1>
@if ($number !== null)
<div class="muted">{{ $number }}</div>
@endif
</div>

@yield('content')
</body>
</html>
