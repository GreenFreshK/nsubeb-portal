<details class="card"><summary>Scheduled changes and history</summary>
@php($orgs=Illuminate\Support\Facades\DB::table('units')->orderBy('name')->get()->keyBy('id'))
<form method="post" class="grid">@csrf
@foreach(['unit_id'=>'Unit to move','parent_id'=>'New parent'] as $key=>$label)<label>{{ $label }}<select name="{{ $key }}">@foreach($orgs->where('active',1) as $o)<option value="{{ $o->id }}">{{ $o->code }} / {{ $o->name }}</option>@endforeach</select></label>@endforeach
<label>Effective date<input name="effective" type="date" required></label><label>Reason<input name="reason" required maxlength="150"></label><button name="move" value="plan">Request change</button></form>
<p>Approval requires another authorised officer. Overdue changes take effect when processed.</p>
@php($plans=Illuminate\Support\Facades\DB::table('planned_moves')->latest('id')->simplePaginate(20))
@foreach($plans as $m)
<form method="post">@csrf<input type="hidden" name="move_id" value="{{ $m->id }}">{{ $m->effective }} / {{ $orgs[$m->unit_id]->name }} to {{ $orgs[$m->parent_id]->name }} / {{ $m->reason }} / {{ $m->state }} / Officer {{ $m->officer }}
@if($m->pending)@if($m->state==='pending'&&auth()->id()!==$m->officer)<button name="move" value="approve">Approve</button>@endif<button name="move" value="cancel">Cancel</button>@endif</form>@endforeach
{{ $plans->links() }}
@php($log=Illuminate\Support\Facades\DB::table('unit_history')->latest('id')->simplePaginate(20,['*'],'history'))
<h3>Effective history</h3>@foreach($log as $h)<p>{{ $h->effective }} / {{ $h->name }} / Parent {{ $orgs->get($h->parent_id)?->code }} / {{ $h->reason }}</p>@endforeach{{ $log->links() }}</details>
