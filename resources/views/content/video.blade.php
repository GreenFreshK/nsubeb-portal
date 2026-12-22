@extends('layout')
@section('title', $x ? 'Change a video lesson' : 'Add a video lesson')
@section('body')
<x-page-header :title="$x ? 'Change a video lesson' : 'Add a video lesson'" subtitle="Save the words first. The video file is uploaded on the next page."><x-button href="/content" variant="secondary" icon="arrow-left">My content</x-button></x-page-header>
@if(! App\Bunny::ready())<x-alert type="warning">Video storage not configured. You can save the words now and upload the file later.</x-alert>@endif
<form method="post" enctype="multipart/form-data" class="card">@csrf @include('content._place')
<label>Description<textarea name="body" rows="4" maxlength="6000">{{ old('body', App\RichText::source($x->body ?? '')) }}</textarea></label>
<div class="grid"><x-file name="captions" label="Captions (.vtt)" accept=".vtt" :help="($x->captions ?? null) ? 'Captions are already there. A new file replaces them.' : 'Words on the screen, for learners who cannot hear.'"/></div>
<label>Transcript<textarea name="transcript" rows="6" maxlength="100000">{{ old('transcript', $x->transcript ?? '') }}</textarea></label>
<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save the draft</button></div></form>
@endsection
