{{--
    An email to a customer in the branded layout. `$html` comes from
    App\Modules\Communications\Queries\EmailBody, which escapes the text of the
    template and every value in it. `$note` is what the sender wrote, plain text.
--}}
@extends('mail.layouts.branded')

@section('content')
@if ($note !== '')
<div style="margin: 0 0 24px; padding: 0 0 24px; border-bottom: 1px solid #e4e4e7;">{!! nl2br(e($note), false) !!}</div>
@endif
{!! $html !!}
@endsection
