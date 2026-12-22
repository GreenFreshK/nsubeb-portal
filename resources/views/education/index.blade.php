@extends('layout')
@section('title','Education registry')
@section('body')
@include('education.nav')
<h1>{{ ucfirst($kind) }} directory</h1>
@if($narrowClasses)<p class="notice">Filter by school to select a class.</p>@endif
@if($e->units('reports.manage')->where('id',$view['scope'])->exists())
<details class="card"><summary>Configure dashboard and exports</summary>
<p>{{ $view['source']===$view['scope']?'Local layout':'Inherited layout' }}. Applies to {{ $units->get($view['scope'])?->name }}. Select an organisation in the directory filters for a local override. Set order to zero to hide a widget.</p>
<form method="post">@csrf<input type="hidden" name="unit" value="{{ $view['scope'] }}">
<div class="grid"><label>Title<input name="title" required value="{{ $view['title'] }}"></label><label>Reporting days<input type="number" name="period" value="{{ $view['period'] }}"></label>
<label>Display<select name="chart"><option>list</option><option @selected($view['chart']==='bars')>bars</option></select></label>
<label>Default orientation<select name="orientation"><option>landscape</option><option @selected(($view['presentation']['orientation']??'')==='portrait')>portrait</option></select></label>
<label>Register order<select name="sorting"><option value="asc">A to Z</option><option value="desc" @selected(($view['presentation']['sorting']??'')==='desc')>Z to A</option></select></label>
@php $audiences=Illuminate\Support\Facades\DB::table('roles')->where('active',1)->get(); @endphp
@foreach($view['allWidgets'] as $i=>$k)<div><label>Widget title<input name="labels[]" value="{{ $view['presentation']['labels'][$i]??'' }}"></label><label>Audience<select name="roles[]"><option value="">All authorised viewers</option>@foreach($audiences as $role)<option value="{{ $role->id }}" @selected(($view['presentation']['roles'][$i]??null)==$role->id)>{{ $role->name }}</option>@endforeach</select></label></div><label>{{ str_contains($k,'.')?substr($k,2):$k }}<input type="number" min="0" name="widgets[]" value="{{ $view['widgets'][$k] }}"></label>@endforeach</div>
<h3>Export columns</h3>@foreach($view['allColumns'] as $col)<label><input type="checkbox" name="columns[]" value="{{ $col }}" @checked(in_array($col,$view['columns']))>{{ $col }}</label>@endforeach
<button name="action" value="presentation">Save presentation</button></form></details>
@endif
@if($stats)<h2>{{ $view['title'] }}</h2><p>Activity over the last {{ $view['period'] }} days. Expiry window follows the applicable policy.</p>
<section class="stats">@foreach(collect($view['visible'])->filter()->sort() as $label=>$order)
@php $data=$stats[$label]??'Unavailable';$customTitle=$view['presentation']['labels'][array_search($label,$view['allWidgets'])]??null; @endphp
<div class="card">@if(is_scalar($data))<strong>{{ $data }}</strong>{{ $customTitle?:$label }}@else
<h3>{{ $customTitle?:ucfirst(str_replace('_id','',str_contains($label,'.')?substr($label,2):$label)) }}</h3>
@forelse($data as $key=>$n)
@php
$filter=['a.group_id'=>'group_id','a.category'=>'category','a.employment'=>'employment','a.work'=>'work','a.designation'=>'designation','p.gender'=>'gender','h.enrolment'=>'enrolment','Classes'=>'class_id','Qualifications'=>'award','LGEA'=>'area'][$label]??null;
$caption=$label==='Classes'?($classes->get($key)?->name??'Class '.$key):($label==='LGEA'?($units->get($key)?->name??'Local jurisdiction'):($refs->get($key)?->name??'Unassigned'));
@endphp
<p>@if($filter)<a href="{{ request()->fullUrlWithQuery([$filter=>$key,'page'=>1]) }}">{{ $caption }}</a>@else {{ $caption }} @endif &middot; {{ $n }} @if($view['chart']==='bars')<progress max="{{ max(1,$stats['Total']) }}" value="{{ $n }}"></progress>@endif</p>@empty<p>No recorded values</p>@endforelse
@endif</div>@endforeach</section>@endif
@if($kind==='school')<a class="button" href="/dashboard">Register organisation</a>
@elseif($e->units($kind.'.create')->exists())
<details class="card" id="register"><summary>Register {{ $kind }}</summary><form method="post">@csrf
<label>Organisation<select name="unit" required><option value="">Select</option>
@foreach($units as $u)@if($kind==='staff'||$u->kind==='school')<option data-path="{{ implode(',',App\Scope::path($u->id)) }}" value="{{ $u->id }}" @selected(request('unit')==$u->id)>{{ $u->name }}</option>@endif @endforeach</select></label>
@include('education.fields',['form'=>$kind])
<button>Register {{ $kind }}</button></form></details>
@endif
@if($kind==='learner'&&$e->units('learner.create')->exists())<section class="card subject-hero" id="bulk"><div><h3>Bulk learner admission</h3><span class="muted">Admit a whole class by typing, with Excel, or from a photo of a paper list.</span></div><x-button href="/learners/bulk" icon="user-plus">Open bulk admission</x-button></section>@endif
@if($e->units('registry.import')->exists())
<details class="card" id="{{ $kind==='learner'?'imports':'bulk' }}"><summary>{{ $kind==='learner'?'Guardian import and earlier batches':'Bulk import centre' }}</summary>
@foreach($kind==='learner'?['guardian']:[$kind,$kind.'-update'] as $batchKind)
<h3>{{ ucfirst($batchKind) }}</h3><p><a href="/sheets/{{ $batchKind }}">Download Excel template and reference codes</a></p>
<form method="post" action="/sheets/{{ $batchKind }}" enctype="multipart/form-data">@csrf<label>Completed workbook (up to the configured limit)<input required type="file" name="file" accept=".xlsx"></label><button>Preview import</button></form>@endforeach
<h3>My recent batches</h3>
@foreach(Illuminate\Support\Facades\DB::table('import_batches')->where('user_id',auth()->id())->whereIn('kind',$kind==='learner'?['learner','learner-update','guardian','placement']:[$kind,$kind.'-update'])->orderByDesc('created_at')->limit(10)->get(['id','kind','completed','count','created_at','state','expires_at']) as $b)
<p>{{ $b->created_at }} / {{ $b->kind }} / {{ $b->count }} rows /
@if($b->completed)Completed
@elseif($b->expires_at<now()->toDateTimeString())Expired
@elseif($b->state!=='preview')<a href="/imports/{{ $b->id }}">{{ ucfirst($b->state) }} / Progress</a>
@else<a href="/sheets/{{ $b->kind }}/{{ $b->id }}?review=1">Resume review</a>@endif</p>
@endforeach</details>
@endif
<section class="card">
@foreach(Illuminate\Support\Facades\DB::table('report_presets')->where(['user_id'=>auth()->id(),'kind'=>$kind])->get() as $preset)
<a href="/registry/{{ $kind }}?{{ http_build_query(json_decode($preset->filters,true)) }}">{{ $preset->name }}</a> @endforeach
<form><div class="grid">
@if($kind!=='school')<label><input type="checkbox" name="archived" value="1" @checked(request()->boolean('archived'))> Archived only</label>@endif
<label>Name or identifier<input name="q" value="{{ request('q') }}"></label>
@foreach(['area'=>'LGEA','unit'=>'Organisation'] as $k=>$label)<label>{{ $label }}<select name="{{ $k }}"><option value="">All</option>@foreach($units as $u)@if($k==='unit'||$u->kind==='lgea')<option value="{{ $u->id }}" @selected(request($k)==$u->id)>{{ $u->name }}</option>@endif @endforeach</select></label>@endforeach
@foreach(match($kind){'staff'=>['group_id'=>'group','category'=>'category','work'=>'work','employment'=>'employment','designation'=>'designation','award'=>'qualification|professional'],'learner'=>['gender'=>'gender','enrolment'=>'enrolment','class_id'=>'class'],default=>['classification'=>'classification']} as $k=>$t)
<label>{{ ucfirst(str_replace('_id','',$k)) }}<select name="{{ $k }}"><option value="">All</option>
@foreach(match($t){'class'=>$classes,'classification'=>$classifications,default=>$refs->whereIn('type',explode('|',$t))} as $o)
<option value="{{ $o->id }}" @selected(request($k)==$o->id)>{{ $o->name }}</option>@endforeach</select></label>@endforeach
@if($kind==='staff')<label>Expires by<input name="until" type="date" value="{{ request('until') }}"></label>@endif
</div><button>Search</button> <a href="/registry/{{ $kind }}">Clear</a>
@if($e->units('registry.export')->exists())<label>As of<input type="date" name="as_of" value="{{ request('as_of') }}"></label><label>Academic period ending<select name="period_ref"><option value="">Any period</option>@foreach($refs->whereIn('type',['term','session'])->whereNotNull('ends') as $term)<option value="{{ $term->id }}" @selected(request('period_ref')==$term->id)>{{ $term->name }}</option>@endforeach</select></label>
@if($kind==='learner')<label>Placement session<select name="session_id"><option value="">All</option>@foreach($refs->where('type','session') as $session)<option value="{{ $session->id }}" @selected(request('session_id')==$session->id)>{{ $session->name }}</option>@endforeach</select></label>@endif
<label><input type="checkbox" name="extras" value="1"> Include non-confidential custom fields in current register</label><label>PDF orientation<select name="orientation"><option value="">Configured default</option><option>landscape</option><option>portrait</option></select></label>
<label>Report<select name="report">@foreach(App\RegistryReports::options($kind) as $key=>$title)<option data-report value="{{ $key }}" @selected(request('report')===$key)>{{ $title }}</option>@endforeach</select></label><button name="export" value="xlsx">Excel</button> <button name="export" value="pdf">PDF</button>@endif</form>
@forelse($rows as $row)<p class="row">@if(request('as_of')){{ $row->name }}@else<a href="/registry/{{ $kind }}/{{ $row->id }}{{ request()->boolean('archived')?'?archived=1':'' }}">{{ $row->name }}</a>@endif<span>{{ $row->identifier }} &middot; {{ $row->location??'' }} {{ $refs->get($row->category??$row->enrolment??0)?->name }}</span></p>@empty<p>No matching records</p>@endforelse
@include('cms.pager')
<form method="post">@csrf<input type="hidden" name="action" value="preset"><label>Save current filters as<input name="preset" required maxlength="100"></label><button>Save filters</button></form></section>
@foreach($moves as $move)
<form class="card" method="post" action="/movements/{{ $move->id }}">@csrf
<h3>Transfer / {{ $move->identifier }} / {{ $move->stage }}</h3>
<p>{{ $units->get($move->source)?->name??'External' }} to {{ $units->get($move->destination)?->name??'External' }} on {{ $move->effective }}</p>
@if($days=json_decode($move->policy)->days??null)<p>Target date {{ Illuminate\Support\Carbon::parse($move->created_at)->addDays($days)->toDateString() }}</p>@endif
<input type="hidden" name="stage" value="{{ $move->stage }}">
@if($move->stage==='acknowledge')
@php($type=$kind==='staff'?'posting':'enrolment')
<label>{{ ucfirst($type) }}<select name="{{ $type }}">@foreach($refs->where('type',$type)->where('active',1) as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></label>
@if($kind==='learner')<label>Admission number at the new school (optional)<input name="admission" maxlength="64"></label><p class="muted">The learner keeps the same user ID and password.</p>@endif
@endif
@if($move->stage==='correct')
@php($note=Illuminate\Support\Facades\DB::table('audit_events')->where('action','transfer.correct')->where('details->id',$move->id)->latest('id')->first())
<p>{{ json_decode($note->details??'{}')->comment??'' }}</p>
<label>Corrected effective date<input name="effective" type="date" value="{{ $move->effective }}"></label>
@else<button name="decision" value="correct">Return for date correction</button>@endif
<label>Comment<input name="comment"></label><button name="decision" value="advance">{{ ucfirst($move->stage) }}</button> @if($move->stage!=='correct')<button name="decision" value="reject">Reject</button>@endif</form>
@endforeach
@include('cms.pager',['rows'=>$moves])
@endsection
