@extends('layout')
@section('title', $x ? 'Change a lesson' : 'Write a lesson')
@section('body')
<link rel="stylesheet" href="/vendor/quill/quill.snow.css">
<x-page-header :title="$x ? 'Change a lesson' : 'Write a lesson'" subtitle="For every school. It is saved as a draft."><x-button href="/content" variant="secondary" icon="arrow-left">My content</x-button></x-page-header>
<form method="post" enctype="multipart/form-data" class="card">@csrf @include('content._place')
<label for="lesson-body">Lesson</label>
<div id="lesson-tools" hidden><span class="ql-formats"><select class="ql-header" data-plain aria-label="Heading"><option value="2"></option><option value="3"></option><option selected></option></select></span><span class="ql-formats"><button type="button" class="ql-bold" aria-label="Bold"></button><button type="button" class="ql-italic" aria-label="Italic"></button><button type="button" class="ql-underline" aria-label="Underline"></button><button type="button" class="ql-script" value="sub" aria-label="Lowered"></button><button type="button" class="ql-script" value="super" aria-label="Raised"></button></span><span class="ql-formats"><button type="button" class="ql-list" value="ordered" aria-label="Numbered list"></button><button type="button" class="ql-list" value="bullet" aria-label="List"></button><button type="button" class="ql-blockquote" aria-label="Quote"></button><button type="button" class="ql-link" aria-label="Link"></button></span><span class="ql-formats cd-more"><button type="button" id="lesson-image">Picture</button><button type="button" id="lesson-table">Table</button><button type="button" id="lesson-maths">Maths</button></span></div>
<div id="lesson-editor" hidden></div><textarea id="lesson-body" name="body" rows="14">{{ old('body', $x->body ?? '') }}</textarea>
<div class="qf-preview"><small>Preview</small><div id="lesson-preview" class="ln-body"></div></div>
<div class="grid"><x-input name="minutes" type="number" min="1" max="240" label="Reading time in minutes (empty = worked out)" :value="$x->minutes ?? null"/><x-file name="files[]" label="PDF files, up to 5" accept="application/pdf" multiple/></div>
@foreach(json_decode($x->files ?? '[]', true) ?: [] as $f)<label class="check"><input type="checkbox" name="drop[]" value="{{ $f['id'] }}">Remove {{ $f['name'] }}</label>@endforeach
<div class="ba-foot"><span class="muted">"Check your understanding" links to practice of the same week by itself.</span><button class="btn btn-success"><x-icon name="check"/>Save the draft</button></div></form>
<x-modal id="lesson-picture" title="Add a picture"><label>Picture<input type="file" accept="image/png,image/jpeg,image/webp"></label><label>Describe it in words<input type="text" maxlength="200"></label><p role="alert" class="field-error"></p><button type="button" data-put>Add</button></x-modal>
@include('questions._math')<script defer src="/vendor/quill/quill.js"></script><script defer src="/lesson.js?v={{ filemtime(public_path('lesson.js')) }}"></script>
@endsection
