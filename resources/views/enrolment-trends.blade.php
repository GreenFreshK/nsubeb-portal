@extends('layout')
@section('title', 'Enrolment over the sessions')
@section('body')
@php $C = App\Reports\EnrolmentCharts::class; $T = App\Reports\EnrolmentTrend::class; $q = http_build_query($query); $now = end($d['rows']); $was = count($d['rows']) > 1 ? $d['rows'][count($d['rows']) - 2] : null; $base = Arr::except($query, 'last'); @endphp
<x-page-header title="Enrolment over the sessions" :subtitle="$place.' · '.$now['name'].($was ? ' against '.$was['name'] : '')">
<x-button href="/enrolment/charts?{{ http_build_query($base) }}" variant="secondary" icon="chart-column">This session's charts</x-button>
@if($was)<details class="menu ch-sizes" data-menu><summary class="btn"><x-icon name="printer"/>Download poster<x-icon name="chevron-down"/></summary><div class="menu-panel">@foreach($C::SIZES as $size => [$label])<a href="/enrolment/trends/poster?{{ $q }}&size={{ $size }}"><x-icon name="download"/>{{ $label }}</a>@endforeach</div></details>@endif
</x-page-header>
@include('enrolment-filter', ['path' => '/enrolment/trends', 'last' => $f['last']])
<div class="ch-place"><strong>{{ $place }}</strong><span>{{ $was ? $was['name'].' and '.$now['name'] : $now['name'] }}</span></div>
<nav class="tr-range" aria-label="How many sessions">@foreach($T::RANGES as $k => $label)<a href="/enrolment/trends?{{ http_build_query(['last' => $k] + $base) }}" @class(['on' => $f['last'] === (string) $k]) @if($f['last'] === (string) $k) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
@if(! $was)<x-alert type="info">{{ $now['name'] }} is the first session on the portal, so there is nothing to compare it with yet.</x-alert>@elseif($f['last'] !== 'all' && count($d['rows']) < (int) $f['last'])<x-alert type="info">The portal has {{ count($d['rows']) }} sessions so far. More appear here as the years go by.</x-alert>@endif
<section class="en-figures" aria-label="This session against the last">
@foreach([['Learners', 'total'], ['Male', 'male'], ['Female', 'female'], ['Orphans', 'orphans'], ['Repeaters', 'repeaters'], ['Dropouts', 'dropouts']] as [$label, $k])<div class="en-figure"><span>{{ $label }}</span><strong>{{ number_format($now[$k]) }}</strong>@if($was)<small>{{ $now[$k] === $was[$k] ? 'No change' : $T::signed($now[$k] - $was[$k]).($was[$k] ? ' ('.$T::percent($was[$k], $now[$k]).')' : '') }}</small><small class="muted">{{ $was['name'] }}: {{ number_format($was[$k]) }}</small>@endif</div>@endforeach
</section>
@if($was)
<div class="ch-grid ch-half"><section class="card ch-card"><h2>Learners in each session</h2><div class="ch-wrap">{!! $C::svg($C::totals($d['rows'], 560, 330, 15), 560, 330, 'Learners in each session') !!}</div></section>
<section class="card ch-card"><h2>Male and female</h2><div class="ch-wrap">{!! $C::svg($C::lines($d['rows'], 560, 330, 15), 560, 330, 'Male and female learners in each session') !!}</div></section></div>
<section class="card ch-card"><h2>{{ $was['name'] }} and {{ $now['name'] }} by {{ $d['by'] }}</h2><div class="ch-wrap ch-wide">{!! $C::svg($C::pairs($d['areas'], $was['name'], $now['name'], 1000, 400, 16), 1000, 400, 'The last two sessions by '.$d['by']) !!}</div></section>
<section class="card ch-card"><h2>Repeaters and dropouts in each session</h2><div class="ch-wrap ch-wide">{!! $C::svg($C::losses(array_slice($d['rows'], -$C::MOST), 1000, 300, 15), 1000, 300, 'Repeaters and dropouts in each session') !!}</div></section>
@endif
@foreach($tables as $key => $t)@if($t->rows)<section class="card en-panel"><div class="ba-title"><span class="ba-badge"><x-icon name="list-checks"/></span><div><h2>{{ $t->title }}</h2></div><x-export-buttons path="enrolment/trends" :query="$query + ['table' => $key]"/></div>
<div class="en-table"><table><thead><tr>@foreach($t->columns as $k => $c)<th @class(['n' => $k !== 'name'])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>@foreach($t->rows as $row)<tr>@foreach($t->columns as $k => $c)<td @class(['n' => $k !== 'name'])>@if($k === 'name')<strong>{{ $row[$k] }}</strong>@else{{ $c['type'] === 'int' ? number_format($row[$k]) : $row[$k] }}@endif</td>@endforeach</tr>@endforeach</tbody></table></div></section>@endif @endforeach
<p class="muted">The current session counts the learners enrolled now. Earlier sessions count everybody who was in a class.</p>
<div class="ch-tip" id="ch-tip" role="status" hidden></div>
<script defer src="/charts.js"></script>
@endsection
