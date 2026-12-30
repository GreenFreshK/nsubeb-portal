@extends('layout')
@section('title','Curriculum coverage')
@section('body')
@include('education.nav')
<h1>Curriculum coverage</h1>
<form class="card row" method="get"><label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><label>Term<select name="term">@foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->id==$term->id)>{{ $t->name }}, {{ $t->session_name }}</option>@endforeach</select></label><button>Show</button><button name="export" value="xlsx">Excel</button><button name="export" value="pdf">PDF</button></form>
<p>Week {{ $week }} of {{ $term->name }}. Planned weeks count scheme weeks up to the current week for every class subject. Covered weeks count distinct class and scheme-week pairs recorded in the diary with a delivery status that counts as covered.</p>
<table><thead><tr><th>Unit</th><th>Planned weeks to date</th><th>Covered</th><th>Coverage</th><th>Notes submitted</th><th>Approved</th><th>Awaiting review</th></tr></thead><tbody>@forelse($rows as $r)<tr><td>{{ $r['label'] }}</td><td>{{ $r['planned'] }}</td><td>{{ $r['covered'] }}</td><td>@if($r['coverage']!==null)<meter min="0" max="100" value="{{ min(100,$r['coverage']) }}"></meter> {{ $r['coverage'] }}%@else n/a @endif</td><td>{{ $r['submitted'] }}</td><td>{{ $r['approved'] }}</td><td>{{ $r['pending'] }}</td></tr>@empty<tr><td colspan="7">No units.</td></tr>@endforelse</tbody></table>
@endsection
