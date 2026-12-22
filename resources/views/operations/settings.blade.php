@extends('layout')
@section('title','Module settings')
@section('body')
@include('education.nav')
<h1>Module settings</h1>
<p>Settings apply from the effective date to the selected unit and every unit below it, unless a lower unit sets its own value. A headquarters setting can be locked so lower units cannot override it.</p>
<form class="card row"><label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><button>Open</button></form>
<table><thead><tr><th>Setting</th><th>Current value</th><th>Set by</th><th>Change</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row->label }}<br><small>{{ $row->key }} / {{ $row->min }}-{{ $row->max }}</small></td><td>{{ $row->value }} @if($row->locked)<small>Locked</small>@endif</td><td>{{ $row->source }}</td>
<td>@if($row->editable)<form method="post" class="inline">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="policy" value="{{ $row->key }}">
<input type="number" name="amount" min="{{ $row->min }}" max="{{ $row->max }}" value="{{ $row->value }}" aria-label="Value for {{ $row->label }}"><input type="date" name="effective" value="{{ today()->toDateString() }}" aria-label="Effective date">
@if($units[$unit]->kind==='hq')<label><input type="checkbox" name="locked" value="1"> Lock</label>@endif<button>Save</button><button class="quiet" name="reset" value="1">Use inherited</button></form>@else<small>Needs {{ $row->right }}</small>@endif
@if($row->history->isNotEmpty())<details><summary>History</summary>@foreach($row->history as $h)<p>{{ $h->effective }}: {{ $h->amount ?? 'inherited' }} {{ $h->locked?'locked':'' }} (unit {{ $h->unit_id }})</p>@endforeach</details>@endif</td></tr>@endforeach
</tbody></table>
@endsection
