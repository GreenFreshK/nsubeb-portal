@extends('layout')
@section('title','Question bank and CBT')
@section('body')
@include('education.nav')
<h1>Question bank and computer-based tests</h1>
<form class="card row"><label>School or office<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><label>Subject<select name="subject"><option value="">All</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected(request('subject')==$s->id)>{{ $s->name }}</option>@endforeach</select></label><button>Open</button></form>
<details class="card"><summary>Add a question</summary><form method="post">@csrf<input type="hidden" name="action" value="question"><input type="hidden" name="unit" value="{{ $unit }}"><div class="grid">
<label>Subject<select name="subject">@foreach($subjects as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label><label>Level<select name="level"><option value="">Any</option>@foreach($levels as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></label>
<label>Marks<input type="number" step="0.5" name="marks" value="1" min="0.5" max="20"></label></div><label>Question<textarea name="body" required maxlength="2000" rows="3"></textarea></label>
@for($i=0;$i<4;$i++)<label><input type="radio" name="answer" value="{{ $i }}" @checked($i===0)> Option {{ $i+1 }} (select the correct answer)<input name="options[]" maxlength="300"></label>@endfor<button>Add question</button></form></details>
@if($classes->isNotEmpty())<details class="card"><summary>Create a test</summary><form method="post">@csrf<input type="hidden" name="action" value="test"><div class="grid">
<label>Class<select name="class">@foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }} / {{ $c->session_name }}</option>@endforeach</select></label><label>Term<select name="term">@foreach($terms as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
<label>Subject<select name="subject">@foreach($subjects as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label><label>Title<input name="title" required maxlength="120"></label>
<label>Opens<input type="datetime-local" name="opens_at" required></label><label>Closes<input type="datetime-local" name="closes_at" required></label><label>Minutes allowed<input type="number" name="minutes" value="30" min="1" max="300"></label>
<label>Post to result component code (optional)<input name="component" maxlength="32" placeholder="for example ca1"></label></div>
<fieldset><legend>Questions</legend>@foreach($questions as $q)<label><input type="checkbox" name="questions[]" value="{{ $q->id }}"> {{ \Illuminate\Support\Str::limit($q->body, 90) }} ({{ $q->marks }})</label>@endforeach</fieldset><button>Save test</button></form></details>@endif
<section class="card"><h2>Tests</h2>@forelse($tests as $t)<form method="post" class="inline line">@csrf<input type="hidden" name="test" value="{{ $t->id }}"><span>{{ $t->title }} / {{ $t->opens_at }} to {{ $t->closes_at }} / <span class="pill">{{ $t->state }}</span></span>
@if($t->state==='draft')<button name="action" value="publish">Publish</button>@endif @if($t->state==='published')<button class="quiet" name="action" value="close">Close</button>@endif @if($t->component)<button class="quiet" name="action" value="post">Post scores to {{ $t->component }}</button>@endif <a href="/cbt/{{ $t->id }}/results">Results</a></form>@empty<p>No tests yet.</p>@endforelse</section>
<section class="card"><h2>Question bank</h2>@foreach($questions as $q)<form method="post" class="inline line">@csrf<input type="hidden" name="action" value="retire"><input type="hidden" name="question" value="{{ $q->id }}"><span>{{ \Illuminate\Support\Str::limit($q->body, 120) }}</span><button class="quiet">Retire</button></form>@endforeach</section>
@endsection
