@extends('layout')
@section('title',$layout['title'])
@section('body')
@include('education.nav')
<h1>{{ $layout['title'] }}</h1>
<form class="card" method="get"><div class="grid"><label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>As of<input type="date" name="day" value="{{ $day }}" max="{{ today()->toDateString() }}"></label><label>Period from<input type="date" name="from" value="{{ $from }}"></label>
<label>Term<select name="term"><option value="">Term containing the date</option>@foreach($terms as $t)<option value="{{ $t->id }}" @selected($term && $t->id==$term->id)>{{ $t->name }}, {{ $t->session_name }}</option>@endforeach</select></label>
<label>School classification<select name="classification"><option value="">All</option>@foreach($classifications as $c)<option value="{{ $c->id }}" @selected(($f['classification']??0)==$c->id)>{{ $c->name }}</option>@endforeach</select></label></div>
<button>Show</button> <button name="export" value="xlsx">Excel</button> <button name="export" value="pdf">PDF</button></form>
<p>Period {{ $from }} to {{ $day }}. Term: {{ $term->name ?? 'none' }}. Each figure shows its numerator and denominator. Percentages are rounded to one decimal place.</p>
<div class="stats">@foreach($codes as $c)<div class="card"><small>{{ App\Intelligence::INDICATORS[$c][0] }}</small><strong>{{ $total[$c]['value'] ?? 'n/a' }}{{ in_array($c,['qualified','learner_attendance','staff_attendance','registers','coverage']) && ($total[$c]['value'] ?? null) !== null ? '%' : '' }}</strong><span>{{ $total[$c]['detail'] ?? '' }}</span></div>@endforeach</div>
<table><thead><tr><th>Unit</th><th>Schools</th>@foreach($codes as $c)<th>{{ App\Intelligence::INDICATORS[$c][0] }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)<tr><td><a href="/intelligence?unit={{ $row['unit'] }}&day={{ $day }}&from={{ $from }}">{{ $row['label'] }}</a></td><td>{{ count($row['schools']) }}</td>
@foreach($codes as $c)@php $x = $row['m'][$c] ?? null; @endphp<td>{{ $x['value'] ?? 'n/a' }}@if($layout['chart']==='bar' && $x && $x['den'] && $x['num'] !== null)<br><meter min="0" max="{{ $x['den'] }}" value="{{ $x['num'] }}"></meter>@endif<br><small>{{ $x['detail'] ?? '' }}</small></td>@endforeach</tr>
@empty<tr><td colspan="{{ count($codes)+2 }}">No units in this scope.</td></tr>@endforelse</tbody></table>
<details class="card"><summary>What each indicator means</summary>@foreach($codes as $c)<p><strong>{{ App\Intelligence::INDICATORS[$c][0] }}:</strong> {{ App\Intelligence::INDICATORS[$c][1] }}</p>@endforeach</details>
@if($manage)<details class="card"><summary>Configure this view</summary><p>Applies to this unit and every unit below it that has no layout of its own. Currently {{ $layout['source'] ? 'set at unit '.$layout['source'] : 'using the default layout' }}.</p>
<form method="post" action="/intelligence">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><div class="grid"><label>Title<input name="title" maxlength="120" value="{{ $layout['title'] }}"></label><label>Display<select name="chart"><option value="bar">Figures with bars</option><option value="table" @selected($layout['chart']==='table')>Figures only</option></select></label><label>Default period in days<input type="number" name="period" min="1" max="400" value="{{ $layout['period'] }}"></label></div>
<fieldset><legend>Order (0 hides an indicator)</legend>@foreach(App\Intelligence::INDICATORS as $c=>$def)<label>{{ $def[0] }}<input type="number" name="position[{{ $c }}]" min="0" max="99" value="{{ ($i = array_search($c, $layout['indicators'])) === false ? 0 : $i + 1 }}"></label>@endforeach</fieldset><button>Save layout</button></form></details>@endif
@endsection
