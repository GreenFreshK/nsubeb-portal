@extends('layout')
@section('title', 'Customer service report')
@section('body')
<x-page-header title="Customer service report" subtitle="What people ask about, how quickly the team answers and how visitors judge the help.">@if($canExport && $result->rows)<x-export-buttons :query="$f"/>@endif</x-page-header>
<x-card><form method="get" class="ll-filter"><label>From<input type="date" name="from" value="{{ $f['from'] }}"></label><label>To<input type="date" name="to" value="{{ $f['to'] }}"></label><button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>
@if(! $result->rows)<x-card><x-empty icon="chart-column" title="No requests in these days">Choose other dates.</x-empty></x-card>@else
<section class="card"><h2>Requests by topic</h2><div class="bars-wrap">{!! App\Reports\Screen::bars($d, $result->rows) !!}</div><p class="muted">Green: answered by a person. Blue: answered by the assistant. Grey: not answered yet.</p></section>
<section class="card"><div class="table-wrap plain"><table><thead><tr>@foreach($result->columns as $k => $c)<th @class(['n' => $k !== 'name'])>{{ $c['label'] }}</th>@endforeach</tr></thead>
<tbody>@foreach($result->rows as $x)<tr>@foreach($result->columns as $k => $c)<td @class(['n' => $k !== 'name'])>{{ $x[$k] }}</td>@endforeach</tr>@endforeach</tbody>
<tfoot><tr>@foreach($result->columns as $k => $c)<th @class(['n' => $k !== 'name'])>{{ $k === 'name' ? 'Total' : ($result->totals[$k] ?? '') }}</th>@endforeach</tr></tfoot></table></div>
<p class="fingerprint">Fingerprint {{ $result->fingerprint }} · {{ $result->stamp() }}</p></section>@endif
<div class="ch-tip" id="ch-tip" role="status" hidden></div><script defer src="/charts.js"></script>
@endsection
