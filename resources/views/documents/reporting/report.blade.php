{{--
    The PDF of a report (DES-0024). Variables come from
    App\Modules\Reporting\Documents\ReportDocument.
--}}
@extends($layout)

@section('content')
@include('documents.reporting.figures', ['nameLabel' => __('Period'), 'rows' => $totals, 'hasAds' => $hasAds])

<p class="muted">{{ __('The period before is :period.', ['period' => $periodBefore]) }}</p>

@foreach ($tables as $table)
<h2>{{ $table['title'] }}</h2>
@if ($table['rows'] === [])
<p class="muted">{{ __('Nothing in this period.') }}</p>
@else
@include('documents.reporting.figures', ['nameLabel' => $table['nameLabel'], 'rows' => $table['rows'], 'hasAds' => $table['hasAds']])
@endif
@endforeach

<p class="muted" style="font-size: 7.5pt;">{{ __('Leads are the deals that came in during the period. Won and lost deals count on the day they were closed. Won value is what the won deals are worth, not the money received. The time to first contact is of leads from website forms and ads.') }}
@if ($hasAds)
{{ __('The cost per lead and the return on ad spend count only the leads and the won value of the channels or campaigns the money was spent on. A return of 4x means that 4 was won for every 1 spent.') }}
@endif
</p>
@endsection
