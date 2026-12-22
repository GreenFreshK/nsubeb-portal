@extends('layout')
@section('title', 'Staff transfers')
@section('body')
@php $was = old('action'); $hold = array_map('intval', (array) old('people', [])); @endphp
<x-page-header title="Staff transfers" :subtitle="$school ? $school->name : 'Move staff to another school. Their record, user ID and password go with them.'"/>
@if($errors->any() && $was !== 'send')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($approvals->isNotEmpty())<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="check"/></span><h2>Transfers to approve ({{ $approvals->count() }})</h2></div>
<form method="post" action="/staff/transfers">@csrf<input type="hidden" name="office" value="1"><div class="en-table"><table><thead><tr><th><input type="checkbox" data-check-all="approvals" aria-label="Select all"></th><th>Name</th><th>Designation</th><th>From</th><th>To</th><th>Reason</th></tr></thead><tbody>
@foreach($approvals as $m)<tr><td><input type="checkbox" name="moves[]" value="{{ $m->id }}" data-check-group="approvals" aria-label="{{ $m->first_name }} {{ $m->surname }}"></td><td><strong>{{ $m->surname }}, {{ $m->first_name }}</strong><br><small class="muted">{{ $m->identifier }}</small></td><td>{{ $m->designation ?? 'Not set' }}</td><td>{{ $m->from }}</td><td>{{ $m->to }}</td><td>{{ $m->why }}</td></tr>@endforeach</tbody></table></div>
<div class="bh-foot"><button class="btn btn-danger-outline" name="action" value="refuse">Refuse</button><button class="btn btn-success" name="action" value="approve"><x-icon name="check"/>Approve</button></div></form></section>@endif

<x-card><form method="get" class="ll-filter">
@if($schools->count() > 1)<label>School<select name="school" data-searchable data-autosubmit><option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>@endif
@if($school)<label>Search<input name="q" value="{{ $q }}" maxlength="80" placeholder="Name, user ID or file number"></label>@endif
<button class="btn btn-secondary"><x-icon name="search"/>Show</button></form></x-card>
@if(! $school)<x-card><x-empty icon="school" title="Choose a school">Pick the school the person works in now.</x-empty></x-card>@else

@if($incoming->isNotEmpty())<section class="card" id="incoming"><div class="ba-title"><span class="ba-badge"><x-icon name="user-plus"/></span><div><h2>Coming to this school ({{ $incoming->count() }})</h2><p class="muted">Their record, user ID and password come along.</p></div></div>
<form method="post" action="/staff/transfers">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><div class="en-table"><table><thead><tr><th><input type="checkbox" data-check-all="in" aria-label="Select all"></th><th>Name</th><th>Designation</th><th>Coming from</th><th>Reason</th></tr></thead><tbody>
@foreach($incoming as $m)<tr><td>@if($m->stage === 'acknowledge')<input type="checkbox" name="moves[]" value="{{ $m->id }}" data-check-group="in" aria-label="{{ $m->first_name }} {{ $m->surname }}">@endif</td><td><strong>{{ $m->surname }}, {{ $m->first_name }}</strong><br><small class="muted">{{ $m->identifier }}</small></td><td>{{ $m->designation ?? 'Not set' }}</td><td>{{ $m->from }}</td><td>{{ $m->why }}@if($m->stage !== 'acknowledge')<br><small class="muted">Waiting for approval</small>@endif</td></tr>@endforeach</tbody></table></div>
<div class="bh-foot"><button class="btn btn-danger-outline" name="action" value="refuse" data-confirm="Refuse these transfers? The staff stay in their school."><x-icon name="x"/>Refuse</button><button class="btn btn-success" name="action" value="accept"><x-icon name="check"/>Take in</button></div></form></section>@endif

@if($outgoing->isNotEmpty())<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="arrow-right"/></span><div><h2>On the way to another school ({{ $outgoing->count() }})</h2><p class="muted">They stay here until the new school takes them in.</p></div></div>
<div class="en-table"><table><thead><tr><th>Name</th><th>To</th><th>Waiting for</th><th class="right"><span class="sr-only">Take back</span></th></tr></thead><tbody>
@foreach($outgoing as $m)<tr><td><strong>{{ $m->surname }}, {{ $m->first_name }}</strong><br><small class="muted">{{ $m->identifier }}</small></td><td>{{ $m->to }}</td><td>{{ $m->stage === 'acknowledge' ? 'The new school' : 'Approval' }}</td>
<td class="right"><form method="post" action="/staff/transfers">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="moves[]" value="{{ $m->id }}"><button class="btn btn-secondary btn-sm" name="action" value="cancel" data-confirm="Take back the transfer of {{ $m->first_name }} {{ $m->surname }}?"><x-icon name="undo-2"/>Take back</button></form></td></tr>@endforeach</tbody></table></div></section>@endif

@if(! $rows->total())<x-card><x-empty icon="users" title="No staff found">Clear the search, or add staff first.</x-empty></x-card>@else
<form method="post" action="/staff/transfers">@csrf<input type="hidden" name="school" value="{{ $school->id }}">
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="users"/></span><div><h2>Send staff to another school</h2><p class="muted">Tick them, then choose Transfer.</p></div></div>
<div class="en-table"><table><thead><tr><th><input type="checkbox" data-check-all="staff" aria-label="Select all"></th><th>#</th><th>Name</th><th>User ID</th><th>Designation</th></tr></thead><tbody>
@foreach($rows as $p)<tr><td><input type="checkbox" name="people[]" value="{{ $p->id }}" data-check-group="staff" @checked(in_array((int) $p->id, $hold, true)) aria-label="{{ $p->first_name }} {{ $p->surname }}"></td><td class="num">{{ $rows->firstItem() + $loop->index }}</td><td><a href="/staff/{{ $p->id }}"><strong>{{ $p->surname }}, {{ $p->first_name }} {{ $p->middle_name }}</strong></a></td><td><span class="id-chip">{{ $p->identifier }}</span></td><td>{{ $p->designation ?? 'Not set' }}<br><small class="muted">{{ $p->work }}</small></td></tr>@endforeach</tbody></table></div>
<div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }}</span><x-pagination :rows="$rows"/></div></section>
<div class="pm-bar" data-check-bar="staff" hidden><strong><span data-check-count="staff">0</span> selected</strong><button type="button" class="btn" data-open="st-send"><x-icon name="arrow-right"/>Transfer</button></div>
<x-modal id="st-send" title="Transfer to another school" :data-auto-open="$was === 'send'">@if($was === 'send' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="staff">0</strong> selected. {{ $ask ? 'Headquarters approves first, then the new school takes them in.' : ($schools->count() > 1 ? 'They move at once to a school in your own area. Any other school has to take them in first.' : 'The new school takes them in. Until then they stay here.') }} Their classes and subjects in this school end.</p>
<label>New school<select name="to" data-searchable><option value="">Choose the school</option>@foreach($others->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected((int) old('to') === (int) $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>
<label>Reason<select name="reason" data-plain>@foreach($reasons as $x)<option value="{{ $x->id }}" @selected((int) old('reason') === (int) $x->id)>{{ $x->name }}</option>@endforeach</select></label>
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-success" name="action" value="send"><x-icon name="check"/>Transfer</button></div></x-modal></form>@endif
@endif
@endsection
