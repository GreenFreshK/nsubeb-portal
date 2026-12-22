@extends('layout')
@section('title', 'Chat settings')
@section('body')
<link rel="stylesheet" href="/chat.css">
<x-page-header title="Chat settings" subtitle="What visitors see, when the team works, and the ready answers."/>
<form method="post" action="/support/settings">@csrf
<x-card><h2>The chat</h2>
<div class="wd-hours"><label><input type="checkbox" name="enabled" value="1" @checked(old('_token') ? old('enabled') : $s['enabled'])>Chat is on</label><label><input type="checkbox" name="guests" value="1" @checked(old('_token') ? old('guests') : $s['guests'])>People who are not signed in may write</label><label><input type="checkbox" name="bot" value="1" @checked(old('_token') ? old('bot') : $s['bot'])>The assistant answers first</label></div><br>
<div class="wd-grid"><label>Title<input name="title" maxlength="40" value="{{ old('title', $s['title']) }}" required></label><label>Name of the team<input name="team" maxlength="60" value="{{ old('team', $s['team']) }}" required></label><label>Name of the assistant<input name="bot_name" maxlength="40" value="{{ old('bot_name', $s['bot_name']) }}" required></label><label>Longest voice note (seconds)<input type="number" name="voice_seconds" min="15" max="300" value="{{ old('voice_seconds', $s['voice_seconds']) }}" required></label></div>
<label>Greeting<textarea name="greeting" rows="2" maxlength="500" required>{{ old('greeting', $s['greeting']) }}</textarea></label></x-card>
<x-card><h2>Working hours</h2>
<div class="wd-hours">@foreach(App\Support::DAYS as $n => $day)<label><input type="checkbox" name="days[]" value="{{ $n }}" @checked(in_array($n, old('_token') ? old('days', []) : $s['days']))>{{ $day }}</label>@endforeach</div><br>
<div class="wd-grid"><label>From<input type="time" name="from" value="{{ old('from', $s['from']) }}" required></label><label>To<input type="time" name="to" value="{{ old('to', $s['to']) }}" required></label></div>
<label>Answer sent when nobody is there<textarea name="away" rows="2" maxlength="500" required>{{ old('away', $s['away']) }}</textarea></label></x-card>
<x-card><h2>Topics and ready answers</h2>
<label>Topics the visitor can choose, one on each line<textarea name="topics" rows="6" maxlength="2000" required>{{ old('topics', implode("\n", $s['topics'])) }}</textarea></label>
<label>Ready answers for the team, one on each line<textarea name="replies" rows="6" maxlength="8000">{{ old('replies', implode("\n", $s['replies'])) }}</textarea></label>
<button class="btn"><x-icon name="check"/>Save</button></x-card>
</form>
@if($versions->isNotEmpty())<x-card><h2>Earlier versions</h2><ul>@foreach($versions as $v)<li>Version {{ $v->version }}, {{ \Illuminate\Support\Carbon::parse($v->created_at)->timezone('Africa/Lagos')->format('j M Y, H:i') }}, {{ $v->name }}{{ $v->state === 'published' ? ' (in use)' : '' }}</li>@endforeach</ul></x-card>@endif
@endsection
