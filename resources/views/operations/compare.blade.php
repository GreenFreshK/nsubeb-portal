@extends('layout')
@section('title', 'Compare terms')
@section('body')
@php $totals = collect($result->rows)->where('_total', true)->keyBy('_measure'); $areas = collect($result->rows)->where('_total', false)->groupBy('area'); $last = count($periods) - 1; @endphp
<x-card title="Compare terms and sessions">
<x-slot:actions>@if($canExport)<x-export-buttons :query="$query"/>@endif</x-slot:actions>
<form method="get" class="compare-form">
<div class="grid">
<label>Area<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id == $f['unit'])>{{ $u->name }}</option>@endforeach</select></label>
<label>School type<select name="classification"><option value="">All school types</option>@foreach($classifications as $c)<option value="{{ $c->id }}" @selected(($f['classification'] ?? 0) == $c->id)>{{ $c->name }}</option>@endforeach</select></label>
</div>
<fieldset class="period-picks"><legend>Periods to compare (2 to {{ App\Reports\CompareReport::MAX_PERIODS }})</legend>
@foreach($choices->groupBy(fn ($p) => $p->type === 'term' ? 'Session '.$p->session : 'Whole sessions') as $group => $list)
<div class="period-group"><strong>{{ $group }}</strong>@foreach($list as $p)<label class="check"><input type="checkbox" name="periods[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $f['periods']))> {{ $p->type === 'term' ? $p->name : $p->label }}</label>@endforeach</div>
@endforeach
</fieldset>
<details class="measure-picks"><summary>Indicators ({{ count($f['measures']) }} of {{ count(App\Reports\CompareReport::MEASURES) }})</summary><div class="period-group">
@foreach(App\Reports\CompareReport::MEASURES as $code => [$label])<label class="check"><input type="checkbox" name="measures[]" value="{{ $code }}" @checked(in_array($code, $f['measures']))> {{ $label }}</label>@endforeach
</div></details>
<x-button size="sm">Compare</x-button>
</form>
</x-card>

<div class="subject-hero"><div><h3>{{ $result->filters['Unit'] }}</h3><span class="muted">{{ $result->filters['Periods'] }} · School type {{ $result->filters['School type'] }} · Generated {{ $result->stamp() }} · Fingerprint {{ $result->fingerprint }}</span></div></div>

<div class="stats">
@foreach(['enrolment' => ['users', 'blue'], 'learner_attendance' => ['calendar-check', 'green'], 'performance' => ['trending-up', 'purple'], 'pass_rate' => ['clipboard-check', 'orange']] as $code => [$icon, $color])
@if($row = $totals->get($code))
<x-stat :label="$row['indicator']" :value="$row['p'.$last]" :icon="$icon" :color="$color" :sub="$row['change'] !== '' ? $row['change'].' since '.$periods[0]->label : 'Was '.$row['p0'].' in '.$periods[0]->label"/>
@endif
@endforeach
</div>

<x-card title="All schools in the area">
<div class="table-wrap"><table class="compare-table"><thead><tr><th>Indicator</th>@foreach($periods as $p)<th>{{ $p->label }}</th>@endforeach<th>Change</th><th>Trend</th></tr></thead><tbody>
@foreach($totals as $row)<tr><td><strong>{{ $row['indicator'] }}</strong></td>@foreach($periods as $i => $p)<td class="num">{{ $row['p'.$i] }}</td>@endforeach<td class="num">{{ $row['change'] }}</td><td>@include('operations._trend', ['trend' => $row['trend']])</td></tr>@endforeach
</tbody></table></div>
<p class="muted">Each figure is the Educational intelligence figure for that period: counts over the period's own dates (to the vacation date, or to today while it runs), and enrolment, staff and ratio on its last day. Average score, pass rate, results and lesson coverage are per term. Change runs from the earliest to the latest period; Better or Worse follows whether a higher figure is good.</p>
</x-card>

@if($areas->isNotEmpty())
<x-card title="By area">
<div class="table-wrap"><table class="compare-table"><thead><tr><th>Area</th><th>Indicator</th>@foreach($periods as $p)<th>{{ $p->label }}</th>@endforeach<th>Change</th><th>Trend</th></tr></thead><tbody>
@foreach($areas as $area => $list)@foreach($list as $n => $row)<tr>@if($n === array_key_first($list->all()))<td rowspan="{{ $list->count() }}"><strong>{{ $area }}</strong></td>@endif<td>{{ $row['indicator'] }}</td>@foreach($periods as $i => $p)<td class="num">{{ $row['p'.$i] }}</td>@endforeach<td class="num">{{ $row['change'] }}</td><td>@include('operations._trend', ['trend' => $row['trend']])</td></tr>@endforeach @endforeach
</tbody></table></div>
</x-card>
@endif
@endsection
