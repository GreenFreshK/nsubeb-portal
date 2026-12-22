@extends('layout')
@section('title','Inspection activity')
@section('body')
@include('education.nav')
<h1>Inspection activity</h1>
<form class="card row"><label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><label>From<input type="date" name="from" value="{{ $from }}"></label><label>To<input type="date" name="to" value="{{ $to }}"></label><button>Show</button><button name="export" value="xlsx">Excel</button><button name="export" value="pdf">PDF</button></form>
<table><thead><tr><th>Unit</th><th>Scheduled</th><th>Completed</th><th>Average score</th><th>Open actions</th><th>Overdue</th><th>Resolved or verified</th></tr></thead><tbody>@foreach($rows as $r)<tr><td>{{ $r['label'] }}</td><td>{{ $r['scheduled'] }}</td><td>{{ $r['completed'] }}</td><td>{{ $r['average'] !== null ? $r['average'].'%' : 'n/a' }}</td><td>{{ $r['open'] }}</td><td>{{ $r['overdue'] }}</td><td>{{ $r['closed'] }}</td></tr>@endforeach</tbody></table>
@endsection
