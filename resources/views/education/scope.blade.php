@extends('layout')
@section('title','Organisation and policy')
@section('body')
@include('education.nav')
<h1>Organisation and policy</h1>
@if($root)
@include('education.moves')
<details class="card"><summary>Permitted relationships</summary>
<p>Create types in <a href="/registry/configuration?type=org">Configuration Centre</a>. An explicit relationship list replaces the subtype default for new placements.</p>
<form method="post" class="grid">@csrf<input type="hidden" name="action" value="edge">
@foreach(['parent','child'] as $key)<label>{{ ucfirst($key) }}<select name="{{ $key }}">@foreach($types as $k=>$name)<option value="{{ $k }}">{{ $name }}</option>@endforeach</select></label>@endforeach
<label>Rule<select name="active"><option value="1">Allow</option><option value="0">Disallow</option></select></label><button>Save relationship</button></form>
@foreach($edges as $edge)<p>{{ $types[$edge->parent]??'Archived' }} &rarr; {{ $types[$edge->child]??'Archived' }} / {{ $edge->active?'Allowed':'Disabled' }}</p>@endforeach</details>
<details class="card"><summary>Unit responsibilities and availability</summary>
<form method="post" class="grid">@csrf<input type="hidden" name="action" value="unit"><label>Organisation<select name="id">@foreach(Illuminate\Support\Facades\DB::table('units')->where('kind','!=','hq')->orderBy('position')->get() as $u)<option value="{{ $u->id }}">{{ $u->name }} / {{ $u->active?'Active':'Inactive' }} / {{ $u->position }} / {{ $u->responsibility }}</option>@endforeach</select></label>
<label>Responsibility<input name="responsibility"></label><label>Order<input name="position" type="number" required></label><label>Availability<select name="active"><option value="1">Active</option><option value="0">Inactive</option></select></label><button>Save unit</button></form></details>
@endif
@if($units->has($unit))
<form class="card row"><label>Policy scope<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><button>Inspect</button></form>
<p>Import permissions use 1 for allowed and 0 for disabled. Column policies use 0 to exclude, 1 for optional and 2 for required. Identity columns remain mandatory. Reject repeated keys flags duplicate workbook identities even when the first row is invalid. Existing duplicate records always require correction or a separate authorised update workbook.</p>
@foreach(App\Scope::rules() as $key=>[$default,$min,$max])
@php($v=App\Scope::resolve($unit,$key,null,$default))
<details class="card"><summary>{{ ucfirst(str_replace('_',' ',$key)) }} / {{ $v->amount }} / {{ $unit==$v->unit_id?'Local':'Inherited' }} {{ $v->locked?'(locked)':'' }}</summary>
@if($units[$unit]->kind==='hq'||(!$v->locked&&$key!=='reports_locked'))
<form method="post" class="grid">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="policy" value="{{ $key }}">
<label>Value ({{ $min }} to {{ $max }})<input type="number" name="amount" min="{{ $min }}" max="{{ $max }}" value="{{ $v->amount }}"></label>
<label>Effective<input type="date" name="effective" value="{{ date('Y-m-d') }}"></label>
@if($units[$unit]->kind==='hq')<label><input type="checkbox" name="locked" value="1" @checked($v->locked)> Lock statewide</label>@endif
<button>Save version</button><button name="reset" value="1">Reset to inherited</button></form>@endif
@foreach(Illuminate\Support\Facades\DB::table('scope_rules')->where(['unit_id'=>$unit,'policy'=>$key])->latest('id')->limit(20)->get() as $h)<p>v{{ $h->id }} / {{ $h->effective }} / {{ $h->amount??'Reset' }} / Officer {{ $h->officer }}</p>@endforeach</details>
@endforeach @endif
@endsection
