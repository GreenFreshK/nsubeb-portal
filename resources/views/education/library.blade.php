@extends('layout')
@section('title','Templates and notices')
@section('body')
@include('education.nav')
@php $learner = App\LearnerLogin::version(auth()->id()) !== null; @endphp
<h1>{{ $learner ? 'Notices' : 'Templates and notices' }}</h1>
@if($units->count() > 1)<form class="card row"><select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select><button>Open</button></form>@endif
<section class="card"><h2>Inbox</h2>@forelse($inbox as $n)<h3>{{ $n->title }}</h3><p>{{ $n->body }}</p>@empty<p>No current notices.</p>@endforelse
@unless($learner)<details><summary>Mute events</summary><form method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}">@foreach(App\Library::EVENTS as $event)<label><input type="checkbox" name="mute[]" value="{{ $event }}" @checked($muted->contains($event))>{{ $event }}</label>@endforeach <button name="action" value="preferences">Save preferences</button></form></details>@endunless</section>
@if($manage)
<details class="card"><summary>New version</summary>
<p>Reuse a code for a revision. Create document and notice categories in Configuration Centre. Arrange sections on separate lines. Available tokens are {unit}, {date}, {event} and {reference}.</p>
<form method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><div class="grid">
<label>Code<input name="code" required></label><label>Title<input name="title" required></label>
<label>Category<select name="category">@foreach(Illuminate\Support\Facades\DB::table('catalog')->whereIn('type',['template_category','notice_category'])->where('active',1)->get() as $c)<option value="{{ $c->id }}">{{ $c->type }} / {{ $c->name }}</option>@endforeach</select></label>
<label>Event<select name="event"><option value="">Printable document</option>@foreach(App\Library::EVENTS as $ev)<option>{{ $ev }}</option>@endforeach</select></label>
<label>Inbox role<select name="role_id"><option value="">None</option>@foreach(Illuminate\Support\Facades\DB::table('roles')->where('active',1)->get() as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select></label>
<label>Delay in minutes<input type="number" name="delay" value="0"></label></div>
<label>Sections<textarea name="body" rows="6" required></textarea></label><details><summary>Printable form layout</summary>
<p>Use the same section name on successive lines. Order controls the sequence of sections and fields. Use only non-confidential administrative values.</p>
<div class="grid"><label>Header<input name="header"></label><label>Footer<input name="footer"></label><label>Labels<select name="style"><option value="inline">Beside answers</option><option value="stacked">Above answers</option></select></label></div>
<div id="lines"></div><button type="button" id="addline">Add field</button></details>
<button name="action" value="draft">Save draft</button></form></details>
<section class="card"><h2>Versions</h2>
@foreach($versions as $v)<details><summary>{{ $v->title }} / v{{ $v->id }} / {{ $v->state }}</summary><pre>{{ $v->event?App\Library::render($v->body,$unit,$v->event):App\Library::document($v,$unit) }}</pre>
<form method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="id" value="{{ $v->id }}">
@if($v->state==='draft')<button name="action" value="publish">Publish</button>@endif
<button name="action" value="archive">Archive</button><label>Copy code<input name="code" value="{{ $v->code }}"></label><button name="action" value="copy">Duplicate as draft</button></form></details>@endforeach</section>
@foreach($live->whereNull('event') as $v)<form class="card" method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="id" value="{{ $v->id }}">@foreach(json_decode($v->layout??'{}',true)['fields']??[] as $i=>$f)<label>{{ $f['section'] }} / {{ $f['label'] }}<input type="{{ $f['type'] }}" name="answer[{{ $i }}]" @required($f['required'])></label>@endforeach<button name="action" value="issue">Issue {{ $v->title }}</button></form>@endforeach
@endif
@if($manage)<section class="card"><h2>Issued documents</h2>@foreach($issued as $print)<details><summary>{{ $print->created_at }} / v{{ $print->version_id }}</summary><pre>{{ $print->body }}</pre></details>@endforeach</section>@endif
@endsection
