@extends('layout')
@section('title', 'Staff and learners')
@section('body')
@php $C = App\Reports\EnrolmentCharts::class; $q = http_build_query($query); $n = $d['sum']; @endphp
<x-page-header title="Staff and learners" :subtitle="$place.' · '.$d['session']">
<details class="menu ch-sizes" data-menu><summary class="btn"><x-icon name="printer"/>Download poster<x-icon name="chevron-down"/></summary><div class="menu-panel">@foreach($C::SIZES as $size => [$label])<a href="/enrolment/staffing/poster?{{ $q }}&size={{ $size }}"><x-icon name="download"/>{{ $label }}</a>@endforeach</div></details>
</x-page-header>
@include('enrolment-filter', ['path' => '/enrolment/staffing'])
<div class="ch-place"><strong>{{ $place }}</strong><span>{{ $d['session'] }}</span></div>
<section class="en-figures" aria-label="Staff and learners">
@foreach([['Learners', number_format($n['learners'])], ['All staff', number_format($n['staff'])], ['Teachers', number_format($n['teachers'])], ['Other staff', number_format($n['others'])], ['Learners per teacher', App\Reports\StaffingReport::say($n['ratio'])]] as [$label, $value])<div class="en-figure"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>@endforeach
</section>
<section class="card ch-card"><h2>Learners per teacher by {{ $d['by'] }}</h2><p class="muted">A higher column means bigger classes for each teacher.</p><div class="ch-wrap ch-wide">{!! $C::svg($C::ratios($d['rows'], $n['ratio'], 1000, 420, 16), 1000, 420, 'Learners per teacher by '.$d['by']) !!}</div></section>
@if(count($d['rows']) > 1)<section class="card ch-card"><h2>Share of teachers and share of learners</h2><p class="muted">Where the learners' column is the taller one, the {{ $d['by'] }} has fewer teachers than its learners call for.</p><div class="ch-wrap ch-wide">{!! $C::svg($C::pairs($d['rows'], 'Teachers', 'Learners', 1000, 400, 16, 'staff', '%'), 1000, 400, 'Share of teachers and of learners by '.$d['by']) !!}</div></section>@endif
<div class="ch-grid ch-half"><section class="card ch-card"><h2>Learners by gender</h2><div class="ch-wrap">{!! $C::svg($C::gender($d['boys'], $d['girls'], 420, 360, 17), 420, 360, 'Learners by gender') !!}</div></section>
<section class="card ch-card"><h2>Staff by gender</h2><div class="ch-wrap">{!! $C::svg($C::gender($n['male'], $n['female'], 420, 360, 17, 'staff'), 420, 360, 'Staff by gender') !!}</div></section></div>
<section class="card en-panel"><div class="ba-title"><span class="ba-badge"><x-icon name="list-checks"/></span><div><h2>{{ $t->title }}</h2><p class="muted">Staff posted to the schools{{ $d['day'] ? ' on '.date('j F Y', strtotime($d['day'])) : ' now' }}.</p></div><x-export-buttons path="enrolment/staffing" :query="$query"/></div>
<div class="en-table"><table><thead><tr>@foreach($t->columns as $k => $c)<th @class(['n' => $k !== 'name'])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>@foreach($t->rows as $row)<tr>@foreach($t->columns as $k => $c)<td @class(['n' => $k !== 'name', 'en-total' => $k === 'each'])>@if($k === 'name')<strong>{{ $row[$k] }}</strong>@else{{ $c['type'] === 'int' ? number_format($row[$k]) : $row[$k] }}@endif</td>@endforeach</tr>@endforeach</tbody>
<tfoot><tr>@foreach($t->columns as $k => $c)<td @class(['n' => $k !== 'name'])>{{ $k === 'name' ? 'Total' : ($k === 'each' ? App\Reports\StaffingReport::say($n['ratio']) : number_format($t->totals[$k] ?? 0)) }}</td>@endforeach</tr></tfoot></table></div></section>
<div class="ch-tip" id="ch-tip" role="status" hidden></div>
<script defer src="/charts.js"></script>
@endsection
