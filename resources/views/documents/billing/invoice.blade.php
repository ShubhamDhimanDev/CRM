{{--
    The PDF of an invoice (DES-0011 "Tax invoice content"). Variables come from
    App\Modules\Billing\Documents\InvoiceDocument. Customers read it: never add
    cost prices or margins.
--}}
@extends($layout)

@section('content')
<table>
<tr>
<td style="width: 55%; padding-right: 16px;">
<div class="muted">{{ __('Bill to') }}</div>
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

@include('documents.partials.lines')

@if ($notes !== null)
<h2>{{ __('Notes') }}</h2>
<p class="text">{{ $notes }}</p>
@endif

@if ($terms !== null || $bankDetails !== [])
<div style="page-break-inside: avoid;">
<h2>{{ __('Payment') }}</h2>
@if ($terms !== null)
<p class="text">{{ $terms }}</p>
@endif
<div style="width: 55%;">
@include('documents.partials.details', ['details' => $bankDetails])
</div>
</div>
@endif

@if ($invoiceFooter !== null)
<p class="text muted" style="margin-top: 18px;">{{ $invoiceFooter }}</p>
@endif
@endsection
