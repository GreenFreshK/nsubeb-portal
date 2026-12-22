@extends('layout')
@section('title','Configuration Centre')
@section('body')
@include('education.nav')
<div class="page-header"><h1>Configuration Centre</h1>@if(App\Ops::root('branding.manage'))<div class="page-actions"><a class="btn btn-secondary" href="/configuration/branding">Portal branding</a><a class="btn btn-ghost" href="/ui-kit">UI kit</a></div>@endif</div>
<form class="card row"><label>Register<select name="type">@foreach($types as $t)<option @selected($type===$t) value="{{ $t }}">{{ ucfirst(str_replace('_',' ',$t)) }}</option>@endforeach</select></label><button>Open register</button></form>
<h2>{{ ucfirst(str_replace('_',' ',$type)) }}</h2>
<form method="post" class="card">@csrf
<input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="id" value="{{ $edit?->id }}">
<div class="grid">
<label>Stable code<input required name="code" @readonly($edit) value="{{ $edit?->code }}" pattern="[a-z][a-z0-9_-]{1,60}"></label>
<label>Name<input required name="name" value="{{ $edit?->name }}"></label>
<label>Order<input type="number" name="position" value="{{ $edit?->position??0 }}"></label>
<label>Availability<select name="active"><option value="1">Active</option><option value="0" @selected($edit&&!$edit->active)>Archived</option></select></label>
@if(in_array($type,['category','level','term','week','community','subject','org','progression','template_category','notice_category','behaviour','library_category','inventory_category']))
<label>Parent<select name="parent_id"><option value="">None</option>
@foreach($refs->whereIn('type', ['template_category'=>['template_group'],'notice_category'=>['notice_group'],'progression'=>['level'],'category'=>['group','category'],'level'=>['education'],'term'=>['session'],'week'=>['term'],'community'=>['ward'],'subject'=>['subject_group'],'org'=>['org'],'behaviour'=>['behaviour_domain'],'library_category'=>['library_category'],'inventory_category'=>['inventory_category']][$type])->where('active',1) as $parent)
<option value="{{ $parent->id }}" @selected($parent->id===($edit->parent_id??null))>{{ $parent->name }} / {{ $parent->code }}</option>@endforeach</select></label>
@endif
@if($type==='progression')
<label>Destination level (same level for repetition)<select name="target_id">@foreach($refs->where('type','level')->where('active',1) as $level)<option value="{{ $level->id }}" @selected(($edit->target_id??null)===$level->id)>{{ $level->name }}</option>@endforeach</select></label>
@endif
@if($type==='session')<label>Current session<select name="eligible"><option value="0">No</option><option value="1" @selected($edit->eligible??false)>Yes</option></select></label>@endif
@if(in_array($type,['category','group','appointment','workflow']))<label>{{ $type==='workflow'?'Target days':'Maximum appointment days (blank for open)' }}<input type="number" name="days" min="1" value="{{ $edit->days??'' }}"></label>@endif
@if(in_array($type,['employment','enrolment','work','operation','workflow','attendance_status','delivery_status']))
<label>{{ $type==='workflow'?'Require review before approval (codes: '.implode(', ',App\Ops::WORKFLOWS).')':($type==='attendance_status'?'Counts as attended':($type==='delivery_status'?'Counts as covered':($type==='work'?'Counts as teaching':'Counts as active'))) }}<select name="eligible"><option value="0">No</option><option value="1" @selected($edit->eligible??false)>Yes</option></select></label>@endif
@if($type==='workflow')
@foreach(['review_role','approval_role','receipt_role'] as $key)
<label>{{ ucfirst(str_replace('_',' ',$key)) }}<select name="{{ $key }}"><option value="">Any authorised officer</option>
@foreach(Illuminate\Support\Facades\DB::table('roles')->where('active',1)->orderBy('name')->get() as $role)<option value="{{ $role->id }}" @selected(($edit->$key??null)===$role->id)>{{ $role->name }}</option>@endforeach</select></label>@endforeach
@endif
@if(in_array($type,['session','term','week']))
@foreach(['starts','ends'] as $key)<label>{{ ucfirst($key) }}<input type="date" name="{{ $key }}" value="{{ $edit->$key??'' }}" required></label>@endforeach
@endif
@if(in_array($type,['appointment','category']))
<label>Required document<select name="document_id"><option value="">None</option>@foreach($refs->where('type','document')->where('active',1) as $doc)<option value="{{ $doc->id }}" @selected(($edit->document_id??null)===$doc->id)>{{ $doc->name }}</option>@endforeach</select></label>
@endif
@if($type==='document')
<label>Register<select name="applies_to"><option value="">General</option>@foreach(['school','staff','learner'] as $module)<option @selected(($edit->applies_to??null)===$module)>{{ $module }}</option>@endforeach</select></label>
<label>Requirement<select name="mandatory"><option value="0">Optional</option><option value="1" @selected($edit->mandatory??false)>Required for transfer</option></select></label>
@endif
@if(str_ends_with($type,'_field'))
<label>Visibility<select name="confidential"><option value="1">Confidential</option><option value="0" @selected(isset($edit)&&!$edit->confidential)>Registry viewers</option></select></label>
<label>Applies under<select name="scope_id"><option value="">Statewide</option>@foreach(Illuminate\Support\Facades\DB::table('units')->where('active',1)->get() as $u)<option value="{{ $u->id }}" @selected(($edit->scope_id??0)===$u->id)>{{ $u->name }}</option>@endforeach</select></label>
<label>Section<input name="section" value="{{ $edit->section??'' }}"></label><label>Help text<input name="help" value="{{ $edit->help??'' }}"></label>
<label>Maximum text length<input name="max_length" type="number" value="{{ $edit->max_length??'' }}"></label><label>Choices separated by commas<input name="choices" value="{{ implode(', ',json_decode($edit->choices??'[]',true)) }}"></label>
<label>Private field type<select name="format">@foreach(['text','long','date','number','single','multiple','boolean'] as $f)<option @selected(($edit->format??null)===$f)>{{ $f }}</option>@endforeach</select></label>
<label>Required<select name="mandatory"><option value="0">Optional</option><option value="1" @selected($edit->mandatory??false)>Required</option></select></label>
@endif
</div><button>{{ $edit?'Save changes':'Create' }}</button></form>
<section class="card">@foreach($list as $item)<p class="row"><a href="?type={{ $type }}&edit={{ $item->id }}">{{ $item->name }}</a><span>{{ $item->code }} / {{ $item->active?'Active':'Archived' }} / {{ $refs->get($item->parent_id??0)?->name }}</span></p>@endforeach</section>
@endsection
