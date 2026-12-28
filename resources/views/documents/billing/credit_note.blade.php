{{--
    The PDF of a credit note (DES-0023). Variables come from
    App\Modules\Billing\Documents\CreditNoteDocument. Customers read it.
--}}
@extends($layout)

@section('content')
<table>
<tr>
<td style="width: 55%; padding-right: 16px;">
<div class="muted">{{ __('Credit to') }}</div>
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
@include('documents.partials.details', ['details' => $invoice])
</td>
</tr>
</table>

<h2>{{ __('Reason') }}</h2>
<p class="text">{{ $reason }}</p>

<table class="lines">
<thead>
<tr>
<th>{{ __('Description') }}</th>
<th>{{ __('Tax rate') }}</th>
<th class="right">{{ __('Without tax') }}</th>
<th class="right">{{ __('Tax') }}</th>
<th class="right">{{ __('Credited') }}</th>
</tr>
</thead>
<tbody>
@foreach ($lines as $line)
<tr>
<td>
<div class="text">{{ $line['description'] }}</div>
@if ($line['sku'] !== null)
<div class="muted">{{ $line['sku'] }}</div>
@endif
</td>
<td>{{ $line['taxRate'] }}</td>
<td class="right nowrap">{{ $line['net'] }}</td>
<td class="right nowrap">{{ $line['tax'] }}</td>
<td class="right nowrap">{{ $line['total'] }}</td>
</tr>
@endforeach
</tbody>
</table>

<table class="totals">
<tr>
<td>{{ __('Total without tax') }}</td>
<td class="right nowrap">{{ $net }}</td>
</tr>
@foreach ($taxes as $tax)
<tr>
<td>{{ $tax['label'] }}</td>
<td class="right nowrap">{{ $tax['amount'] }}</td>
</tr>
@endforeach
<tr class="total">
<td>{{ __('Total credited') }}</td>
<td class="right nowrap">{{ $total }}</td>
</tr>
</table>
@endsection
