@extends('layout')
@section('title','Identity cards')
@section('body')
@include('education.nav')
<h1>Identity cards</h1>
<form class="card row" method="get"><label>School or office<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>Search<input name="q" value="{{ request('q') }}" placeholder="Surname, registry ID or card number"></label>
<label>Holder<select name="kind"><option value="">All</option><option value="staff" @selected(request('kind')==='staff')>Staff</option><option value="learner" @selected(request('kind')==='learner')>Learners</option></select></label>
<label>Status<select name="state"><option value="">All</option>@foreach(['active','expired','replaced','revoked'] as $s)<option @selected(request('state')===$s)>{{ $s }}</option>@endforeach</select></label><button>Filter</button></form>
@if(session('printed'))<p class="notice"><a href="/cards/print?ids={{ implode(',',session('printed')) }}">Print the new card(s) as PDF</a></p>@endif
@if($issue)
@if($designs->isEmpty())<p class="notice">No published card design is available for this unit. @if(App\Ops::can('cards.manage'))<a href="/cards/designs?unit={{ $unit }}">Create a design</a>@endif</p>@else
<div class="grid">
<form class="card" method="post">@csrf<h2>Issue one card</h2><input type="hidden" name="action" value="issue"><input type="hidden" name="unit" value="{{ $unit }}">
<label>Registry ID<input name="identifier" required placeholder="S-... or L-..."></label>
<label>Design<select name="design">@foreach($designs as $d)<option value="{{ $d->id }}">{{ $d->title }} v{{ $d->version }}</option>@endforeach</select></label><button>Issue card</button></form>
<form class="card" method="post">@csrf<h2>Bulk issue</h2><input type="hidden" name="action" value="bulk"><input type="hidden" name="unit" value="{{ $unit }}">
<p>Issues cards to everyone at this school or office who has no active card, up to {{ $limit }} at a time.</p>
<label>Design<select name="design">@foreach($designs as $d)<option value="{{ $d->id }}">{{ $d->title }} v{{ $d->version }} ({{ json_decode($d->body)->kind }})</option>@endforeach</select></label>
<label>Learner class (optional)<select name="class_id"><option value="">Whole school</option>@foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label><button>Issue cards</button></form>
</div>@endif
@endif
<form method="get" action="/cards/print" target="_blank"><table><thead><tr><th>Print</th><th>Card</th><th>Holder</th><th>Unit</th><th>Valid until</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($cards as $c)<tr><td>@if($c->state==='active')<input type="checkbox" name="ids[]" value="{{ $c->id }}" aria-label="Select card {{ $c->number }}">@endif</td><td>{{ $c->number }}<br><small>{{ $c->design }} v{{ $c->version }}</small></td>
<td>{{ $c->surname }}, {{ $c->first_name }}<br><small>{{ $c->identifier }}</small></td><td>{{ $c->unit_name }}</td><td>{{ $c->valid_until }}</td><td>{{ App\Cards::status($c) }}</td>
<td>@if($issue && $c->state==='active')<a href="/cards/print?ids={{ $c->id }}" target="_blank">PDF</a>@endif</td></tr>
@empty<tr><td colspan="7">No cards match.</td></tr>@endforelse</tbody></table>
<button type="submit">Print selected</button></form>
@include("cms.pager",["rows"=>$cards])
@if($issue)
<details class="card"><summary>Replace or revoke a card</summary>
<form method="post">@csrf<div class="grid"><label>Card<select name="card">@foreach($cards->where('state','active') as $c)<option value="{{ $c->id }}">{{ $c->number }} / {{ $c->surname }}</option>@endforeach</select></label>
<label>Reason<select name="reason">@foreach($reasons as $r)<option value="{{ $r->code }}">{{ $r->name }}</option>@endforeach</select></label>
<label>Replacement design<select name="design"><option value="">Same design, latest version</option>@foreach($designs as $d)<option value="{{ $d->id }}">{{ $d->title }} v{{ $d->version }}</option>@endforeach</select></label></div>
<button name="action" value="replace">Replace card</button> <button class="quiet" name="action" value="revoke">Revoke card</button></form></details>
@endif
@endsection
