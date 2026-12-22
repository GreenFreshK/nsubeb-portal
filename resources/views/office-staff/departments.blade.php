@extends('layout')
@section('title', 'Management staff by department')
@section('body')
<x-page-header title="Management staff by department" :subtitle="$office->name ?? 'SUBEB headquarters and the LGEAs'">@if($canExport)<x-export-buttons :query="$f"/>@endif</x-page-header>
@include('office-staff.tabs', ['on' => 'departments'])
@if($offices->count() > 1)<x-card><form method="get" class="ll-filter"><label>Office<select name="office" data-searchable data-autosubmit><option value="">All offices</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected($office?->id === $o->id)>{{ $o->kind === 'hq' ? 'SUBEB headquarters' : $o->name }}</option>@endforeach</select></label><button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>@endif
@if(! $result->rows)<x-card><x-empty icon="chart-column" title="Nothing to show yet">Add management staff first.</x-empty></x-card>
@else
<section class="card"><div class="card-header"><h2>Men and women in each department</h2></div><ul class="bars-legend">@foreach($d->series() as [$label, $colour])<li><i class="bars-{{ $colour }}"></i>{{ $label }}</li>@endforeach</ul>
<div class="bars-wrap">{!! App\Reports\Screen::bars($d, array_map(fn ($r) => ['name' => $office ? $r['name'] : $r['office'].': '.$r['name']] + $r, $result->rows), $office ? 330 : 440) !!}</div>@if(count($result->rows) > 30)<p class="muted">The chart shows the first 30. The table has all {{ count($result->rows) }}. Choose an office to see its own chart.</p>@endif</section>
<section class="card"><div class="en-table"><table><thead><tr>@foreach($result->columns as $k => $c)<th @class(['n' => $c['type'] === 'int'])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>
@foreach($result->rows as $row)
<tr>@foreach($result->columns as $k => $c)<td @class(['n' => $c['type'] === 'int'])>@if($k === 'name' && $row['_department'])<a href="/office-staff?office={{ $row['_unit'] }}&department={{ $row['_department'] }}">{{ $row['name'] }}</a>@else{{ $c['type'] === 'int' ? number_format($row[$k]) : $row[$k] }}@endif</td>@endforeach</tr>
@endforeach</tbody>
<tfoot><tr><td>Total</td><td></td><td></td>@foreach(['male', 'female', 'total'] as $k)<td class="n">{{ number_format($result->totals[$k]) }}</td>@endforeach</tr></tfoot></table></div><p class="fingerprint">Fingerprint {{ $result->fingerprint }} &middot; {{ $result->stamp() }}</p></section>
@endif
<div class="ch-tip" id="ch-tip" role="status" hidden></div><script defer src="/charts.js"></script>
@endsection
