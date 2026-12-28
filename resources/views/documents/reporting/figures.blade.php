{{-- One table of a report: `$nameLabel` and `$rows`, see report.blade.php. --}}
<table class="lines" style="margin-top: 6px;">
<thead>
<tr>
<th style="width: 30%;">{{ $nameLabel }}</th>
<th class="right">{{ __('Leads') }}</th>
<th class="right">{{ __('First contact') }}</th>
<th class="right">{{ __('Won') }}</th>
<th class="right">{{ __('Lost') }}</th>
<th class="right">{{ __('Win rate') }}</th>
<th class="right">{{ __('Won value') }}</th>
</tr>
</thead>
<tbody>
@foreach ($rows as $row)
<tr>
<td>{{ $row['name'] }}</td>
<td class="right nowrap">{{ $row['leads'] }}</td>
<td class="right nowrap">{{ $row['response'] }}</td>
<td class="right nowrap">{{ $row['won'] }}</td>
<td class="right nowrap">{{ $row['lost'] }}</td>
<td class="right nowrap">{{ $row['winRate'] }}</td>
<td class="right nowrap">{{ $row['value'] }}</td>
</tr>
@endforeach
</tbody>
</table>
