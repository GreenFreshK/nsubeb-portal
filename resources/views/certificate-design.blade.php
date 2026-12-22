@extends('layout')
@section('title', 'Certificate design')
@section('body')
@php $was = old('what'); $val = fn ($what, $key, $now) => $was === $what ? old($key) : $now; @endphp
<x-page-header title="Certificate design" subtitle="What is written on new certificates. Certificates already given never change."><x-button href="/graduates" variant="secondary" icon="graduation-cap">Graduates</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<section class="card" id="board"><div class="ba-title"><span class="ba-badge"><x-icon name="pencil"/></span><div><h2>Signature of the board</h2><p class="muted">On the right of every certificate. The name and logo of the board come from Branding. The head teacher's name is filled in from the staff records of the school.</p></div></div>
<form method="post" action="/certificate-design" enctype="multipart/form-data">@csrf<input type="hidden" name="what" value="board">
<div class="cd-grid"><label>Name <small class="muted">(empty leaves a line to sign on)</small><input name="signer" maxlength="80" value="{{ $val('board', 'signer', $board['signer']) }}"></label><label>Title<input name="signer_title" maxlength="60" required value="{{ $val('board', 'signer_title', $board['signer_title']) }}"></label>
<label>Picture of the signature <small class="muted">(PNG without background is best, up to 512 KB)</small><input type="file" name="signature" accept="image/png,image/jpeg,image/webp"></label></div>
@if($board['signature'])<label class="check"><input type="checkbox" name="remove" value="1"> Remove the signature that is there now</label>@endif
<div class="bh-foot"><button class="btn btn-success"><x-icon name="check"/>Save</button></div></form></section>
@foreach($list as $x)@php $k = $x->education->code; $s = $x->set; @endphp
<section class="card" id="{{ $k }}"><div class="ba-title"><span class="ba-badge"><x-icon name="graduation-cap"/></span><div><h2>{{ $x->education->name }}</h2><p class="muted">{{ $s['on'] ? 'Learners who finish the last class get this certificate.' : 'No certificate is given.' }}</p></div></div>
<div class="cd-two"><form method="post" action="/certificate-design">@csrf<input type="hidden" name="what" value="{{ $k }}">
<label class="check"><input type="checkbox" name="on" value="1" @checked($was === $k ? old('on') : $s['on'])> Give a certificate</label>
<label>Title<input name="title" maxlength="60" required value="{{ $val($k, 'title', $s['title']) }}"></label><label>On the ribbon<input name="stage" maxlength="40" required value="{{ $val($k, 'stage', $s['stage']) }}"></label>
<label>After the name and school <small class="muted">({session} becomes the session)</small><textarea name="statement" rows="3" maxlength="200" required>{{ $val($k, 'statement', $s['statement']) }}</textarea></label>
<label>Title of the head of the school<input name="school_title" maxlength="40" required value="{{ $val($k, 'school_title', $s['school_title']) }}"></label>
<label>Colours<select name="theme" data-plain>@foreach(App\CertificateArt::THEMES as $t => $theme)<option value="{{ $t }}" @selected($val($k, 'theme', $s['theme']) === $t)>{{ $theme['name'] }}</option>@endforeach</select></label>
<div class="bh-foot"><button class="btn btn-success"><x-icon name="check"/>Save</button></div></form>
<a class="ct-sheet" href="/certificate-design/{{ $k }}/preview" target="_blank" rel="noopener"><img src="/certificate-design/{{ $k }}/preview" width="840" height="1188" loading="lazy" alt="Preview of the {{ $x->education->name }} certificate"></a></div></section>@endforeach
@endsection
