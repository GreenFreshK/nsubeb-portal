@extends('layout')
@section('title','Impersonation log')
@section('body')
@include('education.nav')
<h1>Impersonation log</h1>
<form class="card" method="get"><div class="grid"><label>Officer<input name="actor" value="{{ $f['actor'] ?? '' }}"></label><label>Impersonated account<input name="target" value="{{ $f['target'] ?? '' }}"></label>
<label>State<select name="state"><option value="">All</option><option value="open" @selected(($f['state']??'')==='open')>Open</option><option value="ended" @selected(($f['state']??'')==='ended')>Ended</option></select></label>
<label>From<input type="date" name="from" value="{{ $f['from'] ?? '' }}"></label><label>To<input type="date" name="to" value="{{ $f['to'] ?? '' }}"></label></div><button>Filter</button></form>
<table><thead><tr><th>Started</th><th>Officer</th><th>Viewed as</th><th>Mode</th><th>Ended</th><th>Actions</th></tr></thead><tbody>
@forelse($sessions as $s)<tr><td>{{ $s->started_at }}</td><td>{{ $s->actor_name }}<br><small>{{ $s->actor_email }}</small></td><td>{{ $s->target_name }}<br><small>{{ $s->target_email }}</small></td><td>{{ $s->mode }}@if($s->reason)<br><small>{{ $s->reason }}</small>@endif</td>
<td>{{ $s->ended_at ? $s->ended_at.' ('.$s->end_reason.')' : ($s->expires_at <= now() ? 'expired '.$s->expires_at : 'open until '.$s->expires_at) }}</td><td><a href="?session={{ $s->id }}">Show actions</a></td></tr>
@empty<tr><td colspan="6">No impersonation sessions.</td></tr>@endforelse</tbody></table>
@include('cms.pager',['rows'=>$sessions])
@if($open)<section class="card"><h2>Actions in session {{ $open->id }}</h2>@forelse($actions as $a)<p>{{ $a->created_at }} &middot; {{ $a->action }} &middot; <small>{{ \Illuminate\Support\Str::limit($a->details, 160) }}</small></p>@empty<p>No audited actions.</p>@endforelse</section>@endif
@endsection
