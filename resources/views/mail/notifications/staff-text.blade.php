{{-- Plain-text part (text/plain): values are printed unescaped because nothing renders it as HTML. --}}
{!! $branding->name !!}

{!! $title !!}
@if ($body !== null)

{!! $body !!}
@endif
@if ($actionUrl !== null)

{!! $actionLabel !!}: {!! $actionUrl !!}
@endif
@if ($branding->footerText !== null)

--
{!! $branding->footerText !!}
@endif
