@extends('layout')
@section('title','Schemes of work')
@section('body')
@include('education.nav')
<h1>Schemes of work</h1>
<p>Central schemes apply to every school below the publishing unit. A school can adapt a published scheme. Its own published adaptation then applies to that school only. Lesson notes and the diary use the scheme that applies.</p>
<form class="card" method="get"><div class="grid"><label>Unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>Level<select name="level"><option value="">All</option>@foreach($levels as $l)<option value="{{ $l->id }}" @selected(request('level')==$l->id)>{{ $l->name }}</option>@endforeach</select></label>
<label>Subject<select name="subject"><option value="">All</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected(request('subject')==$s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Term<select name="term"><option value="">All</option>@foreach($terms as $t)<option value="{{ $t->id }}" @selected(request('term')==$t->id)>{{ $t->name }}, {{ $t->session_name }}</option>@endforeach</select></label></div><button>Filter</button> <a href="/lessons/coverage?unit={{ $unit }}">Coverage report</a></form>
<table><thead><tr><th>Scheme</th><th>Level / subject / term</th><th>Owner</th><th>State</th><th>Actions</th></tr></thead><tbody>
@forelse($schemes as $s)<tr><td><a href="?unit={{ $unit }}&open={{ $s->id }}">{{ $s->title }}</a>@if($s->parent_id)<br><small>Adapted from {{ $s->parent_id }}</small>@endif</td><td>{{ $s->level_name }} / {{ $s->subject_name }} / {{ $s->term_name }}</td><td>{{ $s->unit_id==$unit ? 'This unit' : 'Unit '.$s->unit_id }}</td><td>{{ $s->state }}</td>
<td><form method="post" class="inline">@csrf<input type="hidden" name="scheme" value="{{ $s->id }}"><input type="hidden" name="unit" value="{{ $unit }}">
@if($s->unit_id==$unit && $author && $s->state==='draft')<button name="action" value="publish">Publish</button>@endif @if($s->unit_id==$unit && $author && in_array($s->state,['draft','published']))<button class="quiet" name="action" value="archive">Archive</button>@endif
@if($s->unit_id!=$unit && $s->state==='published' && $units[$unit]->kind==='school' && App\Ops::can('scheme.adapt',$unit))<button class="quiet" name="action" value="adapt">Adapt locally</button>@endif</form></td></tr>
@empty<tr><td colspan="5">No schemes yet.</td></tr>@endforelse</tbody></table>
@if($open)<section class="card"><h2>{{ $open->title }} <span class="pill">{{ $open->state }}</span></h2><table><thead><tr><th>Week</th><th>Topic</th><th>Subtopics</th><th>Objectives</th><th>Reference</th><th>Periods</th></tr></thead><tbody>
@foreach($weeks as $w)<tr><td>{{ $w->week }}</td><td>{{ $w->topic }}</td><td>{{ $w->subtopics }}</td><td>{{ $w->objectives }}</td><td>{{ $w->reference }}</td><td>{{ $w->periods }}</td></tr>@endforeach</tbody></table></section>@endif
@if($author)<details class="card" @if($open && $open->unit_id==$unit) open @endif><summary>{{ $open && $open->unit_id==$unit ? 'New version of this scheme' : 'New scheme' }}</summary><form method="post">@csrf<input type="hidden" name="action" value="create"><input type="hidden" name="unit" value="{{ $unit }}">@if($open)<input type="hidden" name="replaces" value="{{ $open->id }}">@endif<div class="grid">
<label>Title<input name="title" required maxlength="160" value="{{ $open->title ?? '' }}"></label>
<label>Level<select name="level">@foreach($levels as $l)<option value="{{ $l->id }}" @selected(($open->level??0)==$l->id)>{{ $l->name }}</option>@endforeach</select></label>
<label>Subject<select name="subject">@foreach($subjects as $s)<option value="{{ $s->id }}" @selected(($open->subject??0)==$s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Term<select name="term">@foreach($terms as $t)<option value="{{ $t->id }}" @selected(($open->term_id??0)==$t->id)>{{ $t->name }}, {{ $t->session_name }}</option>@endforeach</select></label></div>
<label>Weeks, one per line: week | topic | subtopics | objectives | curriculum reference | periods<textarea name="weeks" rows="10" required>@foreach($weeks as $w){{ $w->week }} | {{ $w->topic }} | {{ $w->subtopics }} | {{ $w->objectives }} | {{ $w->reference }} | {{ $w->periods }}
@endforeach</textarea></label><button>Save draft</button></form></details>@endif
@endsection
