@extends('layout')
@section('title', $item ? 'Change a book' : 'Add a book')
@section('body')
@php $v = fn ($k, $else = '') => old($k, $item->$k ?? $else); $pick = fn ($k, $id) => (int) $v($k) === (int) $id; @endphp
<x-page-header :title="$item ? 'Change a book' : 'Add a book'" subtitle="It is saved as a draft. Another library officer approves it before anyone can read it."/>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form class="card lb-form" method="post" action="/elibrary" enctype="multipart/form-data">@csrf<input type="hidden" name="action" value="{{ $item ? 'update' : 'create' }}">@if($item)<input type="hidden" name="item" value="{{ $item->id }}">@endif
<h2>The book</h2><div class="grid"><label>Title<input name="title" value="{{ $v('title') }}" required maxlength="200"></label><label>Writer or publisher<input name="creator" value="{{ $v('creator') }}" maxlength="160"></label></div>
<label>What is it about? (one or two sentences)<textarea name="description" rows="2" maxlength="3000">{{ $v('description') }}</textarea></label>
<label>Kind<select name="format" data-plain data-kinds>@foreach(['text' => 'Text typed here', 'pdf' => 'PDF file', 'audio' => 'Audio file', 'video' => 'Video file'] as $k => $name)<option value="{{ $k }}" @selected($v('format', 'text') === $k)>{{ $name }}</option>@endforeach</select></label>
<label data-kind="text">Text (leave an empty line between paragraphs; start a heading with # and a space)<textarea name="body" rows="12">{{ $v('body') }}</textarea></label>
<label data-kind="pdf audio video">File (PDF, MP3, OGG, M4A, MP4 or WEBM, up to {{ $mb }} MB)<input type="file" name="file" accept=".pdf,.mp3,.ogg,.m4a,.mp4,.webm">@if($item->file_id ?? null)<small class="muted">Leave this empty to keep the file you have.</small>@endif</label>
<h2>Who it is for</h2><div class="grid"><label>Office<select name="unit" data-searchable>@foreach($units as $u)<option value="{{ $u->id }}" @selected((int) old('unit', $item->unit_id ?? 0) === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></label>
<label>Readers<select name="audience" data-plain>@foreach(['all' => 'Staff and learners', 'learner' => 'Learners only', 'staff' => 'Staff only'] as $k => $name)<option value="{{ $k }}" @selected($v('audience', 'all') === $k)>{{ $name }}</option>@endforeach</select></label>
<label>Category<select name="category" data-plain>@foreach($categories as $c)<option value="{{ $c->id }}" @selected($pick('category', $c->id))>{{ $c->name }}</option>@endforeach</select></label>
<label>Subject<select name="subject" data-searchable><option value="">No subject</option>@foreach($subjects as $c)<option value="{{ $c->id }}" @selected($pick('subject', $c->id))>{{ $c->name }}</option>@endforeach</select></label>
<label>Class<select name="level" data-plain><option value="">All classes</option>@foreach($levels as $c)<option value="{{ $c->id }}" @selected($pick('level', $c->id))>{{ $c->name }}</option>@endforeach</select></label></div>
<h2>Permission from the owner</h2><p class="muted">Add only books that NSUBEB wrote or has permission to share.</p><div class="grid"><label>Readers may<select name="licence" data-plain>@foreach(['read' => 'Read it in the portal only', 'download' => 'Read it and download it'] as $k => $name)<option value="{{ $k }}" @selected($v('licence', 'read') === $k)>{{ $name }}</option>@endforeach</select></label>
<label>Permission ends on (leave empty if it does not end)<input type="date" name="licence_expires" value="{{ $v('licence_expires') }}"></label></div>
<label class="check" data-kind="text pdf"><input type="checkbox" name="offline" value="1" @checked($errors->any() ? old('offline') : ($item->offline ?? true))> Readers may keep it in the app and read it without internet</label>
<div class="page-actions"><button><x-icon name="check"/>Save</button><x-button href="{{ $item ? '/elibrary/'.$item->id : '/elibrary/manage' }}" variant="secondary">Cancel</x-button></div></form>
@endsection
