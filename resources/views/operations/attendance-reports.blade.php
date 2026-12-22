@extends('layout')
@section('title','Attendance reports')
@section('body')
@include('education.nav')
<h1>Attendance reports</h1>
<form class="card" method="get"><div class="grid">
<label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>Register<select name="kind"><option value="learner">Learners</option><option value="staff" @selected($kind==='staff')>Staff</option></select></label>
<label>Period<select name="period">@foreach(['week'=>'Week','month'=>'Month','term'=>'Term','session'=>'Session','custom'=>'Custom dates'] as $k=>$v)<option value="{{ $k }}" @selected($type===$k)>{{ $v }}</option>@endforeach</select></label>
<label>Date in period<input type="date" name="day" value="{{ request('day', today()->toDateString()) }}"></label>
<label>Custom from<input type="date" name="from" value="{{ request('from') }}"></label><label>Custom to<input type="date" name="to" value="{{ request('to') }}"></label></div>
<button>Show</button> <button name="export" value="xlsx">Excel</button> <button name="export" value="pdf">PDF</button></form>
<p>{{ $from }} to {{ $to }}. Attendance percentage is attended records divided by recorded records. Missing registers are reported separately and are not counted as absences.</p>
<table><thead><tr><th>Group</th><th>Expected registers</th><th>Submitted</th><th>Missing</th><th>Records</th><th>Attended</th><th>Not attended</th><th>Attendance</th>@foreach($statusNames as $n)<th>{{ $n }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $g)<tr><td>{{ $g['label'] }}</td><td>{{ $g['expected'] }}</td><td>{{ $g['submitted'] }}</td><td>{{ $g['missing'] }}</td><td>{{ $g['marked'] }}</td><td>{{ $g['present'] }}</td><td>{{ $g['absent'] }}</td>
<td>@if($g['rate']!==null)<meter min="0" max="100" value="{{ $g['rate'] }}"></meter> {{ $g['rate'] }}%@else n/a @endif</td>@foreach($statusNames as $n)<td>{{ $g['statuses'][$n] ?? 0 }}</td>@endforeach</tr>@empty<tr><td colspan="8">No registers expected in this period.</td></tr>@endforelse</tbody></table>
<details class="card"><summary>Outstanding registers ({{ count($missing) }}{{ count($missing) >= 300 ? '+' : '' }})</summary>@foreach($missing as $m)<p>{{ $m['day'] }} / {{ $m['school'] }} / {{ $m['register'] }}</p>@endforeach</details>
@if($person)<section class="card"><h2>Individual history</h2>@foreach($person as $p)<p>{{ $p->day }}: {{ $p->name }} {{ $p->note }}</p>@endforeach</section>@endif
@endsection
