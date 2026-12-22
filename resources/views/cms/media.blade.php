@extends('layout')
@section('title','Media library')
@section('body')
@include('cms.nav')<h1>Media library</h1>
@if($upload)<details class="card"><summary>Upload a file</summary>
<form method="post" enctype="multipart/form-data">@csrf
<label>Image or PDF (up to 5 MB)<input type="file" name="file" accept=".png,.jpg,.jpeg,.webp,.pdf" required></label>
<label>Alternative text or document title<input name="alt" required></label>
<label>Caption<input name="caption"></label>
<label>Rights and publication consent reference<input name="rights" required></label>
<button>Upload</button></form></details>@endif
<form class="row"><label>Search media<input name="q" value="{{ request('q') }}"></label><button>Search</button></form>
<div class="grid">@foreach($files as $file)<article class="card">
<a href="/admin/website/media/{{ $file->key }}">@if($file->kind==='image')<img loading="lazy" src="/admin/website/media/{{ $file->key }}?small=1" alt="{{ $file->alt }}">@endif {{ $file->alt }}</a><p>{{ $file->caption }}</p></article>@endforeach</div>
@include('cms.pager',['rows'=>$files])@endsection