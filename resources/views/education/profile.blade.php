@extends('layout')
@section('title','Registry profile')
@section('body')
@include('education.nav')
@php
$db=Illuminate\Support\Facades\DB::class;
$school=$kind==='school';
$staff=$kind==='staff';
$can=fn($right)=>$e->units($right)->where('id',$unit)->exists();
@endphp
<section class="card"><small>{{ $person->identifier }}</small><h1>{{ $person->name }}@if(str_contains((string) ($person->extra ?? ""), "\"sample\":true")) <span class="sample-badge">Sample data</span>@endif</h1>
@if(!$school && !empty($person->user_id))@include('operations.impersonate',['target'=>App\Models\User::find($person->user_id)])@endif
@if(!$private)
@foreach(json_decode(($school?$db::table('school_profiles')->where('unit_id',$unit)->value('extra'):$person->extra)??'{}',true) as $key=>$val)
@php $def=$refs->firstWhere('code',substr($key,2)); @endphp
@if($def&&!$def->confidential&&!((json_decode(($school?$db::table('school_profiles')->where('unit_id',$unit)->value('extra'):$person->extra)??'{}',true)['_versions'][$key]['private']??true)))<p>{{ $def->name }} / {{ $val }}</p>@endif
@endforeach
@endif
@if($school)
@php
$profile=$db::table('school_profiles')->where('unit_id',$id)->first();
$values=(array)$profile+json_decode($profile->extra??'{}',true);
$levels=$db::table('school_levels')->where('unit_id',$id)->pluck('education');
@endphp
<p>{{ $classifications[$units[$id]->classification_id]->name }} / {{ $profile->address??'Address pending' }} / {{ $profile->head??'Head pending' }}</p>
@foreach(['staff','learner'] as $k)@if($can($k.'.view'))<a class="button" href="/registry/{{ $k }}?unit={{ $id }}">{{ ucfirst($k) }} ({{ $e->people($k)->where('h.unit_id',$id)->count() }})</a>@endif @endforeach
<h2>Classes</h2>
@foreach($classes as $c)<p><a href="/registry/learner?class_id={{ $c->id }}">{{ $c->name }}</a> / {{ $refs[$c->session]->name }} / {{ $refs[$c->level]->name }}</p>
@foreach($db::table('level_subjects')->where(['unit_id'=>$c->unit_id,'level'=>$c->level,'active'=>1])->get() as $cs)<small>{{ $refs[$cs->subject]->name }}</small> @endforeach
@endforeach
@if($can('academic.manage'))<details><summary>Offer a subject</summary><form method="post">@csrf
@include('education.fields',['form'=>'teaching','values'=>[]])
<button name="action" value="offer">Add subject</button></form></details>@endif
@if($private)
<details id="edit"><summary>Edit school profile</summary><form method="post">@csrf
<label>Classification<select name="classification_id">@foreach($classifications->where('active',1) as $cl)<option value="{{ $cl->id }}" @selected($cl->id===$units[$id]->classification_id)>{{ $cl->name }}</option>@endforeach</select></label>
@foreach($refs->where('type','education')->where('active',1) as $level)<label><input type="checkbox" name="levels[]" value="{{ $level->id }}" @checked($levels->contains($level->id))>{{ $level->name }}</label>@endforeach
@include('education.fields',['form'=>'school'])<button name="action" value="profile">Save school</button></form></details>@endif
@else
<p>{{ $person->location }} / {{ $person->official??$person->admission??'' }} / {{ $refs[$person->gender]->name }}</p>
@foreach($db::table('registry_changes')->where('person_id',$id)->whereIn('unit_id',$units->keys())->get() as $change)
<p>{{ $change->effective }} / {{ $change->event }} / {{ json_decode($change->snapshot)->after }} / {{ $change->reason }}</p>@endforeach
@if($can($kind.'.edit')&&$can($staff?'staff.post':'learner.enrol'))
<details><summary>{{ $person->archived_at?'Restore record':($staff?'Archive record':'Enrolment status and archiving') }}</summary>
<form method="post">@csrf
@if(!$staff&&!$person->archived_at)<label>New status<select name="enrolment">@foreach($refs->where('type','enrolment')->where('active',1) as $state)<option value="{{ $state->code }}">{{ $state->name }}</option>@endforeach</select></label>@endif
<label>Effective date<input type="date" name="effective" required></label><label>Reason<input name="reason" required></label>
@if(!$staff&&!$person->archived_at)<button name="action" value="status">Update status</button>@endif
<button name="action" value="{{ $person->archived_at?'restore':'archive' }}">{{ $person->archived_at?'Restore':'Archive' }}</button></form></details>
@endif
@if($private)
@if($staff&&app(App\Registry::class)->root(auth()->user(),'access-manage'))
<details><summary>Login account</summary><form method="post">@csrf<input type="hidden" name="action" value="account">
@if(!$person->user_id)<label>Verified account email<input name="email" type="email" required></label><button name="operation" value="create">Create suspended account</button>
@else
@if($db::table('users')->find($person->user_id)->active)<button name="operation" value="suspend">Suspend</button>
@else<button name="operation" value="activate">Activate and issue private setup link</button>@endif
<a href="/access">Manage role assignments</a>@endif</form></details>
@endif
@foreach($db::table('external_references')->where('person_id',$id)->get() as $external)<p>{{ $refs[$external->issuer]->name }} / {{ $external->reference }}</p>@endforeach
@if($refs->where('type','issuer')->where('active',1)->count()&&$can($kind.'.edit'))
<details><summary>Link an educational reference</summary><form method="post">@csrf
<label>Issuer<select name="issuer">@foreach($refs->where('type','issuer')->where('active',1) as $issuer)<option value="{{ $issuer->code }}">{{ $issuer->name }}</option>@endforeach</select></label><label>Reference<input name="reference" required></label><button name="action" value="external">Link reference</button></form></details>@endif
<p>{{ $person->birth ? 'Born '.$person->birth : 'Date of birth not added yet' }} / Emergency contact {{ $person->emergency ?: 'not added yet' }}@if($person->religion) / Religion {{ $refs->get($person->religion)?->name }}@endif</p>
@foreach(json_decode($person->extra??'{}',true) as $key=>$v)
@continue($key==='_versions')
<p>{{ json_decode($person->extra,true)['_versions'][$key]['name']??$refs->firstWhere('code',substr($key,2))?->name }} / {{ $v }}</p>@endforeach
@if($can($kind.'.edit'))<details id="edit"><summary>Edit identity and contacts</summary><form method="post">@csrf<div class="grid">
@foreach(array_merge(['first_name','middle_name','surname','emergency'],$staff?['phone','email','address']:[]) as $field)<label>{{ ucfirst(str_replace('_',' ',$field)) }}<input name="{{ $field }}" value="{{ $person->$field }}"></label>@endforeach
@if($kind==='learner')<label>Admission number (optional)<input name="admission" maxlength="64" value="{{ $person->admission }}"><small>The school's own number. It is not the user ID.</small></label>@endif
@include('education.fields',['form'=>$kind,'onlyExtra'=>true,'values'=>json_decode($person->extra??'{}',true)])</div>
<button name="action" value="edit">Save</button></form></details>@endif
@endif
@foreach($staff?['appointments','postings']:['enrolments','placements'] as $table)
<h2>{{ ucfirst($table) }}</h2>
@foreach($db::table($table)->where('person_id',$id)->whereIn('unit_id',$units->keys())->latest('id')->get() as $h)
<p>{{ $units[$h->unit_id]->name }} / {{ $h->starts }} to {{ $h->ends??'present' }} / {{ $h->reason }}
@if(isset($h->snapshot))
@php($snapshot=json_decode($h->snapshot,true))
{{ implode(' / ',$snapshot['parents']) }} / {{ $snapshot['category'] }} / {{ $snapshot['designation'] }} / {{ $snapshot['employment'] }} / {{ $snapshot['work'] }} / {{ $snapshot['appointment'] }} {{ $h->expires?'expires '.$h->expires:'' }}
@elseif(isset($h->class_id)){{ json_decode($h->definition??'{}')->session??'' }} / {{ $db::table('class_groups')->find($h->class_id)->name }}
@else {{ $refs[$h->posting??$h->enrolment]->name }} {{ $h->admission??'' }} @endif</p>
@endforeach @endforeach
@if($staff)
<h2>Secondary postings</h2>
@foreach($db::table('secondary_postings')->where('person_id',$id)->whereIn('unit_id',$units->keys())->get() as $secondary)
<p>{{ $units[$secondary->unit_id]->name }} / {{ $secondary->starts }} to {{ $secondary->ends }} / {{ $secondary->reason }}</p>@endforeach
@if($can('staff.post'))<details><summary>Additional assignment</summary><form method="post">@csrf
<label>Unit<select name="unit_id">@foreach($units->except($unit) as $to)<option value="{{ $to->id }}">{{ $to->name }}</option>@endforeach</select></label>
<label>Posting type<select name="posting">@foreach($refs->where('type','posting')->where('active',1) as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></label>
<div class="grid"><label>Starts<input type="date" name="starts" required></label><label>Ends<input type="date" name="ends" required></label></div>
<label>Reason<input name="reason" required></label><button name="action" value="secondary">Save assignment</button></form></details>@endif
<h2>Qualifications</h2>
@foreach($db::table('qualifications')->where('person_id',$id)->get() as $q)<p>{{ $refs[$q->award]->name }} / {{ $q->course }} / {{ $q->institution }} / {{ $q->year }} / {{ $q->verified?'Verified':'Unverified' }}</p>
@if(!$q->verified&&$can('staff.appoint')&&$private)<form method="post">@csrf<input type="hidden" name="award_id" value="{{ $q->id }}"><button name="action" value="verify">Verify award</button></form>@endif @endforeach
<h2>Teaching assignments</h2>
@foreach($db::table('teaching')->where('person_id',$id)->whereIn('class_id',$classes->keys())->get() as $t)<p>{{ $classes[$t->class_id]->name }} / {{ $refs->get($t->subject)?->name??'Class teacher' }}</p>@endforeach
@elseif($private)
<h2>Guardians</h2>
@foreach($db::table('guardians')->join('guardian_links','guardian_id','guardians.id')->where('person_id',$id)->get() as $g)<p>{{ $g->name }} / {{ $refs[$g->relationship]->name }} / {{ $g->phone }} {{ $g->primary_contact?'(primary)':'' }}</p>@endforeach
@endif
@if($kind==='learner')<p><a class="button" href="/learners/{{ $id }}/record">School record and report cards</a> @if($can('learner.enrol')&&!$person->archived_at)<a class="button" href="/transfers?school={{ $unit }}&q={{ urlencode($person->identifier) }}">Transfer</a>@endif</p>@endif
@if($staff&&$can('staff.post'))
<details><summary>Request transfer</summary><form method="post">@csrf
<label>Destination<select name="destination">@foreach($db::table('units')->where('active',1)->where('id','!=',$unit)->when(!$staff,fn($b)=>$b->where('kind','school'))->orderBy('name')->get() as $to)<option value="{{ $to->id }}">{{ $to->name }}</option>@endforeach</select></label>
<label>Effective date<input type="date" name="effective" required></label>
<label>Reason<select name="reason">@foreach($refs->where('type','reason')->where('active',1) as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></label>
<button name="action" value="transfer">Request transfer</button></form></details>@endif
@endif
</section>
@if($kind==='learner'&&!$person->archived_at&&$person->user_id&&App\LearnerLogin::canSee((int) $unit))<section class="card"><h2>Login</h2><p>User ID: <strong>{{ $person->identifier }}</strong></p><p class="muted">The user ID never changes.</p><a class="button" href="/learners/logins?school={{ $unit }}&q={{ urlencode($person->identifier) }}">Password and login card</a></section>@endif
@if($school)<section class="card" id="school-code"><h2>School code and learner user IDs</h2><p>School code: <strong>{{ App\LearnerNumber::code((int) $id) }}</strong>. The next learner admitted gets <strong>{{ App\LearnerNumber::preview((int) $id) }}</strong>.</p>
@if(App\Ops::root('school.edit'))<details><summary>Change the school code</summary><form method="post" action="/schools/{{ $id }}/code">@csrf<label>School code<input name="code" required minlength="2" maxlength="5" value="{{ App\LearnerNumber::code((int) $id) }}"></label><p class="muted">User IDs already given do not change.</p><button>Save code</button></form></details>@endif</section>
<section class="card"><h2>Classes and arms</h2><p class="muted">The school registers the arms of its classes.</p><a class="button" href="/class-arms?school={{ $id }}">Open classes and arms</a></section>@endif
@foreach($school?[]:($staff?['appointment'=>'staff.appoint','qualification'=>'staff.edit','teaching'=>'academic.manage']:['placement'=>'learner.enrol','guardian'=>'learner.private']) as $form=>$right)
@if($can($right))
<details class="card"><summary>Add {{ $form }}</summary><form method="post">@csrf
@include('education.fields',['values'=>[]])
@if($form==='appointment')<label>Reason<input name="reason" required></label>@endif
<button name="action" value="{{ $form }}">Save {{ $form }}</button></form></details>
@endif @endforeach
@if($private)
<section class="card"><h2>Private images</h2>
@foreach($e->missing($kind,$unit,$school?null:$id) as $doc)<p>Required document outstanding / {{ $doc }}</p>@endforeach
@foreach($db::table('registry_files')->where('unit_id',$unit)->where('person_id',$school?null:$id)->get() as $file)<a href="/registry-files/{{ $file->id }}">{{ $refs[$file->document]->name }} / {{ $file->created_at }}</a>@endforeach
<form method="post" enctype="multipart/form-data">@csrf
<label>Document<select name="document">@foreach($refs->where('type','document')->where('active',1) as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></label>
@if(!$school)
<label>Evidence for<select name="evidence"><option value="">Profile</option>
@if($staff)
@foreach($db::table('qualifications')->where('person_id',$id)->get() as $award)<option value="qualification-{{ $award->id }}">{{ $award->course }} / {{ $award->year }}</option>@endforeach
@foreach($db::table('appointments')->where(['person_id'=>$id,'unit_id'=>$unit])->get() as $ap)<option value="appointment-{{ $ap->id }}">Appointment / {{ $ap->starts }}</option>@endforeach
@endif
@foreach($db::table('movements')->where('person_id',$id)->where(fn($q)=>$q->where('source',$unit)->orWhere('destination',$unit))->get() as $m)<option value="movement-{{ $m->id }}">Transfer / {{ $m->effective }}</option>@endforeach
</select></label>@endif
<label>JPEG or PNG up to 2 MB<input name="file" type="file" required></label><button name="action" value="upload">Upload</button></form></section>@endif
@endsection
