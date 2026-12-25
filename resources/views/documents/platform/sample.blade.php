{{--
    The sample PDF of the document settings. Variables come from
    App\Modules\Platform\Queries\SampleDocument.
--}}
@extends($layout)

@section('content')
<p>{{ __('This sample shows how your documents look: the paper size, your logo and business details at the top, your brand colour and the footer text.') }}</p>

@include('documents.partials.lines')
@endsection
