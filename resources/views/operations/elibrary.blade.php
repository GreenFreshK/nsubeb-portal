@extends('layout')
@section('title','E-library')
@section('body')
@include('education.nav')
<h1>E-library</h1>
<form class="card" method="get"><div class="grid"><label>Search<input name="q" value="{{ $f['q'] ?? '' }}" placeholder="Title or author"></label>
<label>Category<select name="category"><option value="">All</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(($f['category']??0)==$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Subject<select name="subject"><option value="">All</option>@foreach($subjects as $c)<option value="{{ $c->id }}" @selected(($f['subject']??0)==$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Class level<select name="level"><option value="">All</option>@foreach($levels as $c)<option value="{{ $c->id }}" @selected(($f['level']??0)==$c->id)>{{ $c->name }}</option>@endforeach</select></label>
<label>Format<select name="format"><option value="">All</option>@foreach(['text'=>'Text','pdf'=>'PDF','audio'=>'Audio','video'=>'Video'] as $k=>$v)<option value="{{ $k }}" @selected(($f['format']??'')===$k)>{{ $v }}</option>@endforeach</select></label></div><button>Search</button></form>
@if($item)<section class="card"><h2>{{ $item->title }}</h2><p>{{ $item->creator }} / {{ $item->category_name }} / {{ $item->licence==='download' ? 'Downloadable' : 'Read online only' }}@if($item->licence_expires) / licence until {{ $item->licence_expires }}@endif</p><p>{{ $item->description }}</p>
@if($item->format==='text')<article class="reader">{!! nl2br(e($item->body)) !!}</article>
@elseif($item->format==='pdf')<p><a href="/elibrary/{{ $item->id }}/read" target="_blank">Open PDF</a></p>
@elseif($item->format==='audio')<audio controls preload="none" src="/elibrary/{{ $item->id }}/read"></audio>
@else<video controls preload="none" width="100%" src="/elibrary/{{ $item->id }}/read"></video>@endif
@if($item->licence==='download' && $item->format!=='text')<p><a href="/elibrary/{{ $item->id }}/download">Download</a></p>@endif</section>@endif
<table><thead><tr><th>Title</th><th>Category</th><th>Format</th><th>Licence</th></tr></thead><tbody>@forelse($items as $i)<tr><td><a href="?item={{ $i->id }}">{{ $i->title }}</a><br><small>{{ $i->creator }}</small></td><td>{{ $i->category_name }}</td><td>{{ $i->format }}</td><td>{{ $i->licence==='download'?'Download':'Read only' }}</td></tr>@empty<tr><td colspan="4">No items available to you.</td></tr>@endforelse</tbody></table>
@include('cms.pager',['rows'=>$items])
@if($manageUnits->isNotEmpty())
<details class="card"><summary>Add an item</summary><form method="post" enctype="multipart/form-data">@csrf<input type="hidden" name="action" value="create"><div class="grid">
<label>Publishing unit<select name="unit">@foreach($manageUnits as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></label><label>Title<input name="title" required maxlength="200"></label><label>Author or publisher<input name="creator" maxlength="160"></label>
<label>Category<select name="category">@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label><label>Subject<select name="subject"><option value="">Any</option>@foreach($subjects as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
<label>Class level<select name="level"><option value="">Any</option>@foreach($levels as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
<label>Format<select name="format">@foreach(['text'=>'Text','pdf'=>'PDF','audio'=>'Audio','video'=>'Video'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
<label>Audience<select name="audience"><option value="all">Staff and learners</option><option value="staff">Staff only</option><option value="learner">Learners only</option></select></label>
<label>Licence<select name="licence"><option value="read">Read online only</option><option value="download">Downloadable</option></select></label><label>Licence ends<input type="date" name="licence_expires"></label></div>
<label>Description<textarea name="description" rows="2"></textarea></label><label>Text content (text items)<textarea name="body" rows="5"></textarea></label><label>File (PDF, MP3, OGG, M4A, MP4, WEBM)<input type="file" name="file"></label><button>Save draft</button></form></details>
<section class="card"><h2>Managed items</h2>@foreach($pending as $p)<form method="post" class="inline line">@csrf<input type="hidden" name="item" value="{{ $p->id }}"><span>{{ $p->title }} / {{ $p->format }} / <span class="pill">{{ $p->state }}</span></span>@if($p->state==='draft' && $p->author!==auth()->id())<button name="action" value="publish">Approve and publish</button>@endif @if($p->state!=='withdrawn')<button class="quiet" name="action" value="withdraw">Withdraw</button>@endif</form>@endforeach</section>
<section class="card"><h2>Usage</h2>@foreach($usage as $u)<p>{{ $u->title }}: {{ $u->read_count }} reads, {{ $u->download_count }} downloads, {{ $u->denied_count }} denied</p>@endforeach</section>
@endif
@endsection
