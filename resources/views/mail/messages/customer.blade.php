{{--
    An email to a customer in the branded layout. `$html` comes from
    App\Modules\Communications\Queries\EmailBody, which escapes the text of the
    template and every value in it. `$note` is what the sender wrote, plain text.
    `$footer` (App\Modules\Communications\Data\MarketingFooter) is there for
    follow-ups only; `$openedUrl` is the picture that tells of the opening.
--}}
@extends('mail.layouts.branded')

@section('content')
@if ($note !== '')
<div style="margin: 0 0 24px; padding: 0 0 24px; border-bottom: 1px solid #e4e4e7;">{!! nl2br(e($note), false) !!}</div>
@endif
{!! $html !!}
@if ($openedUrl !== null)
<img src="{{ $openedUrl }}" alt="" width="1" height="1" style="display: block; width: 1px; height: 1px; border: 0;">
@endif
@endsection

@if ($footer !== null)
@section('footer')
<p style="margin: 0 0 8px;">{{ $footer->sender }}</p>
<p style="margin: 0 0 8px;"><a href="{{ $footer->unsubscribeUrl }}" style="color: #71717a; text-decoration: underline;">{{ __('Unsubscribe from emails like this') }}</a></p>
@endsection
@endif
