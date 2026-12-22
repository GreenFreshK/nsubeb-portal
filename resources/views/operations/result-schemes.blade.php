@extends('layout')
@section('title','Assessment schemes')
@section('body')
@include('education.nav')
<h1>Assessment schemes</h1>
<p>A scheme sets the score components, grade bands, pass mark and behaviour scale. Each class result sheet keeps the scheme version that applied when it was opened, so later changes never alter past results. The closest published scheme on the school's path applies.</p>
<form class="card row"><label>Publishing unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><button>Open</button></form>
@php $b = $copy ? json_decode($copy->body, true) : ['components'=>[['code'=>'ca1','name'=>'First test','max'=>20],['code'=>'ca2','name'=>'Second test','max'=>20],['code'=>'exam','name'=>'Examination','max'=>60]],'bands'=>[['min'=>70,'grade'=>'A','remark'=>'Excellent'],['min'=>60,'grade'=>'B','remark'=>'Very good'],['min'=>50,'grade'=>'C','remark'=>'Good'],['min'=>45,'grade'=>'D','remark'=>'Fair'],['min'=>40,'grade'=>'E','remark'=>'Pass'],['min'=>0,'grade'=>'F','remark'=>'Fail']],'pass_mark'=>40,'behaviour_scale'=>5,'education'=>[]]; @endphp
<details class="card" @if($copy) open @endif><summary>{{ $copy ? 'New version of '.$copy->code : 'New scheme' }}</summary><form method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><div class="grid">
<label>Stable code<input name="code" required pattern="[a-z][a-z0-9-]{1,40}" value="{{ $copy->code ?? '' }}"></label><label>Title<input name="title" required maxlength="120" value="{{ $copy->title ?? '' }}"></label>
<label>Pass mark %<input type="number" step="0.1" name="pass_mark" min="0" max="100" value="{{ $b['pass_mark'] }}"></label><label>Behaviour scale (0 for none)<input type="number" name="behaviour_scale" min="0" max="10" value="{{ $b['behaviour_scale'] }}"></label>
<label>Effective from<input type="date" name="effective" value="{{ today()->toDateString() }}"></label></div>
<label>Components, one per line: code, name, maximum<textarea name="components" rows="5">@foreach($b['components'] as $c){{ $c['code'] }}, {{ $c['name'] }}, {{ $c['max'] }}
@endforeach</textarea></label>
<label>Grade bands, one per line: minimum percentage, grade, remark<textarea name="bands" rows="7">@foreach($b['bands'] as $c){{ $c['min'] }}, {{ $c['grade'] }}, {{ $c['remark'] }}
@endforeach</textarea></label>
<fieldset><legend>Applies to (none ticked means all levels)</legend>@foreach($educations as $ed)<label><input type="checkbox" name="education[]" value="{{ $ed->code }}" @checked(in_array($ed->code,$b['education']))> {{ $ed->name }}</label>@endforeach</fieldset>
<button>Save draft</button></form></details>
<section class="card"><h2>Applies here</h2>@forelse($inherited as $d)<p>{{ $d->title }} / {{ $d->code }} v{{ $d->version }} / effective {{ $d->effective }}</p>@empty<p>No published scheme applies here.</p>@endforelse</section>
<table><thead><tr><th>Code</th><th>Version</th><th>Title</th><th>State</th><th>Effective</th><th>Actions</th></tr></thead><tbody>
@foreach($versions as $v)<tr><td>{{ $v->code }}</td><td>{{ $v->version }}</td><td>{{ $v->title }}</td><td>{{ $v->state }}</td><td>{{ $v->effective }}</td><td><form method="post" class="inline">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="id" value="{{ $v->id }}">@if($v->state==='draft')<button name="action" value="publish">Publish</button>@endif @if(in_array($v->state,['draft','published']))<button class="quiet" name="action" value="archive">Archive</button>@endif</form><a href="?unit={{ $unit }}&copy={{ $v->id }}">New version</a></td></tr>@endforeach</tbody></table>
@endsection
