@extends('layout')
@section('title', $x->title)
@section('body')
<article class="ln">@include('learn._item')
<div class="card"><div class="rich ln-body">{!! $x->body !!}</div>
@foreach(json_decode($x->files ?? '[]', true) ?: [] as $f)<p class="no-print"><a href="/learn/file/{{ $f['id'] }}" target="_blank"><x-icon name="file-text"/> {{ $f['name'] }} (PDF)</a></p>@endforeach</div>
@foreach($supplements as $s)<section class="card ln-extra"><h2>From your teacher</h2><div class="rich">{!! $s->body !!}</div>@if($s->file_id)<p class="no-print"><a href="/learn/file/{{ $s->file_id }}" target="_blank"><x-icon name="file-text"/> {{ $s->file_name }}</a></p>@endif<small class="muted">{{ $s->by }}</small></section>@endforeach
<div class="ln-finish no-print">@if($p->completed_at)<p><x-icon name="circle-check"/>You finished this lesson on {{ date('j M Y', strtotime($p->completed_at)) }}.</p>@else<form method="post" action="/learn/lesson/{{ $x->root_id }}" data-offline="Lesson: {{ $x->title }}">@csrf<button class="btn btn-success" name="action" value="complete"><x-icon name="check"/>I have finished this lesson</button></form>@endif</div>
@include('learn._after')</article>
@include('questions._math')
@endsection
