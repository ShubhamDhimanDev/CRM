{{--
    Labelled values, for example the custom fields marked for documents:
    `$details` is a list of `label` and `value`, as `CustomFields::documentValues()`
    gives them.
--}}
@if ($details !== [])
<table class="details">
@foreach ($details as $detail)
<tr>
<td class="label">{{ $detail['label'] }}</td>
<td class="text">{{ $detail['value'] }}</td>
</tr>
@endforeach
</table>
@endif
