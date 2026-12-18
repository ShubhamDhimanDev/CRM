{{--
    A staff notification email (App\Modules\Notifications\Notifications\StaffNotification)
    in the branded layout. Every text is escaped: titles and bodies are plain text.
--}}
@extends('mail.layouts.branded')

@section('content')
<h1 style="margin: 0 0 16px; font-size: 20px; line-height: 1.3; color: #18181b;">{{ $title }}</h1>
@if ($body !== null)
<p style="margin: 0 0 24px; white-space: pre-line;">{{ $body }}</p>
@endif
@if ($actionUrl !== null)
<table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 0 24px;">
<tr>
<td data-brand="button" style="border-radius: 6px; background-color: {{ $branding->accentColour }};">
<a href="{{ $actionUrl }}" target="_blank" rel="noopener" style="display: inline-block; padding: 10px 20px; font-size: 15px; font-weight: bold; text-decoration: none; color: {{ $branding->accentForeground() }};">{{ $actionLabel }}</a>
</td>
</tr>
</table>
<p style="margin: 0; font-size: 12px; color: #71717a; word-break: break-all;">{{ __('If the button does not work, open this link: :url', ['url' => $actionUrl]) }}</p>
@endif
@endsection
