@extends('layout')
@section('title', $m ? 'Change the message' : 'Write a message')
@section('body')
@php $to = old('to', $a['to']); $place = old('place', $a['place'] ?? ''); $by = $units->groupBy('kind'); @endphp
<link rel="stylesheet" href="/vendor/summernote/summernote-lite.min.css">
<script defer src="/vendor/jquery/jquery.min.js"></script><script defer src="/vendor/summernote/summernote-lite.min.js"></script><script defer src="/mail.js?v=2"></script>
<x-page-header :title="$m ? 'Change the message' : 'Write a message'" subtitle="It goes out with the logo and colours of the Board. You see it and can send a test before anybody gets it."><x-button href="/mail" variant="secondary" icon="inbox">All messages</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="/mail/write" id="mail-form" class="ml-form">@csrf @if($m)<input type="hidden" name="id" value="{{ $m->id }}">@endif
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="users"/></span><div><h2>Who gets it?</h2></div></div>
<div class="ml-to" role="radiogroup" aria-label="Who gets it?">
@foreach(['all' => ['All staff', 'Everybody in your offices and schools', 'users'], 'group' => ['A group', 'An office, a department, schools or teachers', 'building-2'], 'people' => ['Chosen staff', 'One person or several, by name', 'user-plus']] as $key => [$label, $hint, $icon])
<label class="ml-pick"><input type="radio" name="to" value="{{ $key }}" @checked($to === $key)><span><x-icon :name="$icon"/><strong>{{ $label }}</strong><small>{{ $hint }}</small></span></label>@endforeach</div>
<div class="grid" data-to="group" @if($to !== 'group') hidden @endif>
<label>Place<select name="place" data-searchable><option value="">All offices and schools</option>
@if($by->has('hq') || ($by->get('lgea')?->count() ?? 0) > 1)<optgroup label="Together">@foreach(App\StaffMail::PLACES as $key => $label)@if($key !== 'hq' || $by->has('hq'))<option value="{{ $key }}" @selected($place === $key)>{{ $label }}</option>@endif @endforeach</optgroup>@endif
@if($by->has('lgea'))<optgroup label="An LGEA with its schools">@foreach($by['lgea'] as $u)<option value="area:{{ $u->id }}" @selected($place === "area:$u->id")>{{ $u->name }} and its schools</option>@endforeach</optgroup><optgroup label="Only the LGEA office">@foreach($by['lgea'] as $u)<option value="unit:{{ $u->id }}" @selected($place === "unit:$u->id")>{{ $u->name }} office</option>@endforeach</optgroup>@endif
@if($by->has('school'))<optgroup label="One school">@foreach($by['school'] as $u)<option value="unit:{{ $u->id }}" @selected($place === "unit:$u->id")>{{ $u->name }}{{ $u->lgea ? ', '.$u->lgea : '' }}</option>@endforeach</optgroup>@endif</select></label>
<label>Department <small class="muted">(offices only)</small><select name="department" data-searchable><option value="">All</option>@foreach($departments as $x)<option @selected(old('department', $a['department'] ?? '') === $x)>{{ $x }}</option>@endforeach</select></label>
<label>Kind of staff<select name="work" data-plain><option value="">All</option>@foreach(App\StaffMail::WORK as $key => $label)<option value="{{ $key }}" @selected(old('work', $a['work'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label></div>
<div data-to="people" @if($to !== 'people') hidden @endif><label>Find a member of staff<input type="search" id="ml-find" autocomplete="off" maxlength="80" placeholder="Type a name or user ID"></label><ul class="ml-found" id="ml-found" hidden></ul>
<ul class="ml-chosen" id="ml-chosen" aria-label="Chosen staff">@foreach($chosen as $p)<li><input type="hidden" name="people[]" value="{{ $p->id }}"><span><strong>{{ $p->first_name }} {{ $p->surname }}</strong><small>{{ $p->place }}</small></span><button type="button" class="icon-btn" aria-label="Take {{ $p->first_name }} {{ $p->surname }} off"><x-icon name="x"/></button></li>@endforeach</ul></div>
</section>

<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="pencil"/></span><div><h2>The message</h2></div>
<label class="ml-start">Start from<select id="ml-start" data-plain><option value="">An empty page</option>@foreach($starts as $name => $html)<option value="{{ $html }}">{{ $name }}</option>@endforeach</select></label></div>
<label>Subject<input name="subject" maxlength="150" required value="{{ old('subject', $subject) }}" placeholder="What is it about?"></label>
<label for="ml-body">Message</label><textarea name="body" id="ml-body" rows="14" required>{{ old('body', $body) }}</textarea>
<p class="muted">Drag a picture into the text, or use the picture button. "Name" puts in each person's own name.</p></section>
<div class="ba-foot ml-foot"><button class="btn btn-secondary" name="next" value="draft">Save as draft</button><span><button type="button" class="btn btn-secondary" id="ml-preview"><x-icon name="eye"/>Preview</button> <button class="btn btn-success" name="next" value="look"><x-icon name="arrow-right"/>Continue</button></span></div>
</form>
<x-modal id="ml-look" title="This is how it looks" class="ml-modal"><div class="ml-sizes"><button type="button" class="btn btn-sm" data-size="wide">Computer</button> <button type="button" class="btn btn-secondary btn-sm" data-size="phone">Phone</button></div><iframe name="ml-frame" title="Preview of the email" class="ml-frame"></iframe></x-modal>
@endsection
