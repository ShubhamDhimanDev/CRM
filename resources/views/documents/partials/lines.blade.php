{{--
    The lines and totals of a quote or invoice, as
    App\Modules\Catalogue\Queries\DocumentFormatter::content() gives them.
    `$paid` may add rows below the total: a list of `label` and `amount`.
--}}
<table class="lines">
<thead>
<tr>
<th>{{ __('Description') }}</th>
<th class="right">{{ __('Quantity') }}</th>
<th class="right">{{ __('Price') }}</th>
<th class="right">{{ __('Tax') }}</th>
<th class="right">{{ __('Amount') }}</th>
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
<td class="right nowrap">{{ $line['quantity'] }}</td>
<td class="right nowrap">{{ $line['unitPrice'] }}</td>
<td class="right nowrap">{{ $line['tax'] }}</td>
<td class="right nowrap">
{{ $line['amount'] }}
@if ($line['discount'] !== null)
<div class="muted">{{ $line['promotion'] ?? __('Discount') }} {{ $line['discount'] }}</div>
@endif
</td>
</tr>
@endforeach
</tbody>
</table>

<table class="totals">
<tr>
<td>{{ __('Subtotal') }}</td>
<td class="right nowrap">{{ $totals['subtotal'] }}</td>
</tr>
@if ($totals['discount'] !== null)
<tr>
<td>{{ __('Discount') }}@if (($totals['promotion'] ?? null) !== null) ({{ $totals['promotion'] }})@endif</td>
<td class="right nowrap">{{ $totals['discount'] }}</td>
</tr>
@endif
@if ($totals['net'] !== null)
<tr>
<td>{{ __('Total without tax') }}</td>
<td class="right nowrap">{{ $totals['net'] }}</td>
</tr>
@endif
@if (! $pricesIncludeTax)
@foreach ($taxes as $tax)
<tr>
<td>{{ $tax['label'] }}</td>
<td class="right nowrap">{{ $tax['amount'] }}</td>
</tr>
@endforeach
@endif
<tr class="total">
<td>{{ __('Total') }}</td>
<td class="right nowrap">{{ $totals['total'] }}</td>
</tr>
@if ($pricesIncludeTax)
@foreach ($taxes as $tax)
<tr class="muted">
<td>{{ __('Includes :tax', ['tax' => $tax['label']]) }}</td>
<td class="right nowrap">{{ $tax['amount'] }}</td>
</tr>
@endforeach
@endif
@foreach ($paid ?? [] as $row)
<tr>
<td>{{ $row['label'] }}</td>
<td class="right nowrap">{{ $row['amount'] }}</td>
</tr>
@endforeach
</table>
