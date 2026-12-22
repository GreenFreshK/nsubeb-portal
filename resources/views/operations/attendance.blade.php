@extends('layout')
@section('title','Attendance')
@section('body')
@include('education.nav')
<h1>Attendance</h1>
<form class="card" method="get"><div class="grid">
<label>School or office<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>Register<select name="kind"><option value="learner">Learners</option><option value="staff" @selected($kind==='staff')>Staff</option></select></label>
<label>Class (learners)<select name="class"><option value="">Choose a class</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($c->id==$class)>{{ $c->name }} / {{ $c->session_name }}</option>@endforeach</select></label>
<label>Date<input type="date" name="day" value="{{ $day }}" max="{{ today()->toDateString() }}"></label></div><button>Open register</button> <a href="/attendance/reports?unit={{ $unit }}">Reports</a></form>
@if($roster !== null)
<section class="card"><h2>{{ $kind==='staff'?'Staff':'Class' }} register for {{ $day }}</h2>
@if(!$working)<p class="notice">{{ $why }}</p>@endif
@if($register)<p>Saved {{ $register->updated_at }}. {{ $editable ? 'You can still edit this register.' : 'The edit window has closed. Use a correction request below.' }}</p>@else<p>Not yet submitted. Unreported registers are counted as missing, not as absences.</p>@endif
@if($canMark && $working && $editable)
<form method="post" data-offline="Attendance{{ $kind === 'staff' ? ' of staff' : ', '.($classes->firstWhere('id', (int) $class)->name ?? 'class') }}">@csrf<input type="hidden" name="action" value="mark"><input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="class" value="{{ $class }}"><input type="hidden" name="day" value="{{ $day }}" data-offline-day="{{ $weekdays }}">
<table><thead><tr><th>Name</th><th>Status</th><th>Note</th></tr></thead><tbody>
@foreach($roster as $p)<tr><td>{{ $p->surname }}, {{ $p->first_name }}<br><small>{{ $p->identifier }}</small>@if($leave && $leave->has($p->id))<br><span class="pill">On leave: {{ $leave[$p->id] }}</span>@endif</td>
<td><select name="status[{{ $p->id }}]" aria-label="Status for {{ $p->surname }}">@if($leave && $leave->has($p->id))<option value="">On approved leave</option>@endif @foreach($statuses as $s)<option value="{{ $s->code }}" @selected(($marks[$p->id]->status ?? null)===$s->id || (!isset($marks[$p->id]) && !($leave && $leave->has($p->id)) && $loop->first))>{{ $s->name }}</option>@endforeach</select></td>
<td><input name="note[{{ $p->id }}]" maxlength="160" value="{{ $marks[$p->id]->note ?? '' }}" aria-label="Note for {{ $p->surname }}"></td></tr>@endforeach</tbody></table>
<details><summary>Scan cards or registry IDs</summary><p>Scan identity card QR codes or type registry IDs, one per line. Scanned people are marked with the chosen status. Everyone else keeps the status selected above.</p>
<label>Status for scanned people<select name="default">@foreach($statuses->where('eligible',1) as $s)<option value="{{ $s->code }}">{{ $s->name }}</option>@endforeach</select></label><textarea name="scan" rows="4"></textarea></details>
<button>Save register</button></form>
@elseif($register)
<table><thead><tr><th>Name</th><th>Status</th><th>Correction</th></tr></thead><tbody>@foreach($roster as $p)<tr><td>{{ $p->surname }}, {{ $p->first_name }}</td><td>{{ $statuses->firstWhere('id', $marks[$p->id]->status ?? 0)?->name ?? ($leave && $leave->has($p->id) ? 'On leave' : 'Not recorded') }}</td>
<td>@if($canMark)<form method="post" class="inline">@csrf<input type="hidden" name="action" value="correct"><input type="hidden" name="register" value="{{ $register->id }}"><input type="hidden" name="person" value="{{ $p->id }}">
<select name="status" aria-label="Corrected status">@foreach($statuses as $s)<option value="{{ $s->code }}">{{ $s->name }}</option>@endforeach</select><input name="reason" required minlength="5" placeholder="Reason" aria-label="Reason"><button>Request</button></form>@endif</td></tr>@endforeach</tbody></table>
@endif</section>
@endif
@if($corrections->isNotEmpty())<section class="card"><h2>Pending corrections</h2>@foreach($corrections as $c)<form method="post" class="inline line">@csrf<input type="hidden" name="action" value="decide"><input type="hidden" name="correction" value="{{ $c->id }}">
<span>{{ $c->day }} {{ $c->kind }} / {{ $c->surname }}, {{ $c->first_name }}: {{ $statuses->firstWhere('id',$c->old_status)?->name ?? 'none' }} to {{ $statuses->firstWhere('id',$c->new_status)?->name }}. {{ $c->reason }}</span>
<input name="comment" placeholder="Comment" aria-label="Comment"><button name="decision" value="approve">Approve</button><button class="quiet" name="decision" value="reject">Reject</button></form>@endforeach</section>@endif
@if($isSchool && $canMark)
<details class="card"><summary>Record staff leave</summary><form method="post">@csrf<input type="hidden" name="action" value="leave"><input type="hidden" name="unit" value="{{ $unit }}"><div class="grid">
<label>Staff member<select name="person">@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->surname }}, {{ $s->first_name }}</option>@endforeach</select></label>
<label>Leave type<select name="leave_type">@foreach($leaveTypes as $t)<option value="{{ $t->code }}">{{ $t->name }}</option>@endforeach</select></label>
<label>Starts<input type="date" name="starts" required></label><label>Ends<input type="date" name="ends" required></label></div><label>Reason<input name="reason" required maxlength="240"></label><button>Submit leave request</button></form></details>
@endif
<section class="card"><h2>Staff leave</h2>@forelse($leaves as $l)<form method="post" class="inline line">@csrf<input type="hidden" name="action" value="leave_decision"><input type="hidden" name="leave" value="{{ $l->id }}">
<span>{{ $l->surname }}, {{ $l->first_name }} / {{ $l->type }} / {{ $l->starts }} to {{ $l->ends }} / <span class="pill">{{ $l->state }}</span></span>
@if(App\Ops::can('attendance.leave', $l->unit_id))@if($l->state==='requested')<button name="decision" value="approved">Approve</button><button class="quiet" name="decision" value="rejected">Reject</button>@endif @if(in_array($l->state,['requested','approved']))<button class="quiet" name="decision" value="cancelled">Cancel</button>@endif @endif</form>@empty<p>No leave recorded.</p>@endforelse</section>
<section class="card"><h2>Closures and holidays</h2><p>Closures apply to the unit where they are recorded and every unit below it.</p>
@foreach($closures as $c)<form method="post" class="inline line">@csrf<input type="hidden" name="action" value="closure_off"><input type="hidden" name="closure" value="{{ $c->id }}"><span>{{ $c->name }} / {{ $c->starts }} to {{ $c->ends }} / unit {{ $c->unit_id }} {{ $c->active ? '' : '(withdrawn)' }}</span>@if($c->active && App\Ops::can('attendance.manage',$c->unit_id))<button class="quiet">Withdraw</button>@endif</form>@endforeach
@if(App\Ops::can('attendance.manage',$unit))<form method="post">@csrf<input type="hidden" name="action" value="closure"><input type="hidden" name="unit" value="{{ $unit }}"><div class="grid"><label>Name<input name="name" required maxlength="120"></label><label>Starts<input type="date" name="starts" required></label><label>Ends<input type="date" name="ends" required></label></div><button>Add closure</button></form>@endif</section>
@endsection
