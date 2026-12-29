{{--
    The branded HTML mail layout (DES-0008 "Staff notifications"): brand name,
    logo, primary colour (header) and accent colour (buttons) from the brand
    settings, the footer line from the email settings. Expects `$branding`
    (App\Modules\Notifications\Data\MailBranding) and a `content` section; a
    `footer` section adds lines at the end.
    Styles are inline because mail clients drop style sheets.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $title ?? $branding->name }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f5; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f4f5;">
<tr>
<td align="center" style="padding: 24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 570px; background-color: #ffffff; border-radius: 8px; overflow: hidden;">
<tr>
<td data-brand="header" style="background-color: {{ $branding->primaryColour }}; color: {{ $branding->primaryForeground() }}; padding: 20px 32px; font-size: 18px; font-weight: bold;">
@if ($branding->logoUrl !== null)
<img src="{{ $branding->logoUrl }}" alt="{{ $branding->name }}" height="40" style="display: block; height: 40px; max-width: 220px; border: 0;">
@else
{{ $branding->name }}
@endif
</td>
</tr>
<tr>
<td style="padding: 32px; font-size: 16px; line-height: 1.5;">
@yield('content')
</td>
</tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 570px;">
<tr>
<td align="center" style="padding: 16px 32px; font-size: 12px; line-height: 1.5; color: #71717a;">
@if ($branding->footerText !== null)
<p style="margin: 0 0 8px; white-space: pre-line;">{{ $branding->footerText }}</p>
@endif
@yield('footer')
<p style="margin: 0;">&copy; {{ date('Y') }} {{ $branding->name }}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
