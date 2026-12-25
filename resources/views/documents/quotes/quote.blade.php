{{--
    The PDF of a quote (DES-0009 "PDF documents"). Variables come from
    App\Modules\Quotes\Documents\QuoteDocument. Customers read it: never add
    cost prices or margins.
--}}
@extends($layout)

@section('content')
<table>
<tr>
<td style="width: 55%; padding-right: 16px;">
<div class="muted">{{ __('For') }}</div>
@foreach ($customer as $line)
@if ($loop->first)
<strong>{{ $line }}</strong><br>
@else
{{ $line }}<br>
@endif
@endforeach
</td>
<td>
@include('documents.partials.details', ['details' => $dates])
@include('documents.partials.details', ['details' => $details])
</td>
</tr>
</table>

@if ($quoteTitle !== null)
<h2>{{ $quoteTitle }}</h2>
@endif
@if ($intro !== null)
<p class="text" style="margin-top: 12px;">{{ $intro }}</p>
@endif

@include('documents.partials.lines')

@if ($terms !== null)
<h2>{{ __('Terms') }}</h2>
<p class="text">{{ $terms }}</p>
@endif
@endsection
