@extends('layout')
@section('title', $t->title)
@section('body')
{{-- No answer, key or explanation is ever written into this page. --}}
<div id="cbt" class="cbt" data-attempt="{{ $a->id }}" data-left="{{ $left ?? '' }}" data-kind="{{ $t->kind }}">
<form method="post" action="/learn/attempt/{{ $a->id }}/submit">@csrf
<header class="cbt-head"><div class="cbt-name"><strong>{{ $t->title }}</strong><small>{{ $subject }}</small></div>
@if($left !== null)<p class="cbt-time" role="timer" aria-label="Time left"><x-icon name="clock"/><b id="cbt-clock">{{ gmdate($left >= 3600 ? 'G:i:s' : 'i:s', $left) }}</b></p>@endif
<span class="cbt-count"><b id="cbt-done">0</b> of {{ count($questions) }} answered</span><small id="cbt-state" class="cbt-state" role="status" aria-live="polite"></small>
<button type="button" class="icon-btn" data-full hidden aria-label="Full screen"><x-icon name="maximize"/></button></header>
@if($t->instructions)<p class="cbt-say">{{ $t->instructions }}</p>@endif
<div class="cbt-body"><div class="cbt-main">
@foreach($questions as $q)<section class="card cbt-q" data-q="{{ $q['n'] }}" @if($q['flagged']) data-flagged @endif aria-labelledby="qh-{{ $q['n'] }}"><div class="cbt-top"><h2 id="qh-{{ $q['n'] }}" tabindex="-1">Question {{ $q['n'] }} <small>of {{ count($questions) }}</small></h2><button type="button" class="btn btn-secondary btn-sm cbt-flag" data-flag aria-pressed="false"><x-icon name="flag"/><span>Flag</span></button></div>
<div class="rich cbt-text">{!! $q['body'] !!}</div>@if($q['image'])<img class="qz-pic" src="/learn/file/{{ $q['image'] }}" alt="{{ $alts[$q['image']] ?? '' }}">@endif
@if($q['options'])<fieldset class="cbt-options"><legend>{{ $q['type'] === 'multiple' ? 'Choose all the correct answers' : 'Choose one answer' }}</legend>@foreach($q['options'] as $k => $o)<label class="cbt-option"><input type="{{ $q['type'] === 'multiple' ? 'checkbox' : 'radio' }}" data-choice name="answer[{{ $q['n'] }}][]" value="{{ $o['key'] }}" @checked(in_array($o['key'], (array) $q['answer'], true))><b>{{ App\Questions::LETTERS[$k] ?? $k + 1 }}</b><span class="rich">{!! $o['text'] !!}</span>@if($o['image'] ?? null)<img class="qz-pic" src="/learn/file/{{ $o['image'] }}" alt="{{ $alts[$o['image']] ?? '' }}">@endif</label>@endforeach</fieldset>
@else<label class="cbt-write">Your answer<input data-text name="answer[{{ $q['n'] }}]" maxlength="100" autocomplete="off" autocapitalize="off" spellcheck="false" @if($q['type'] === 'numeric') inputmode="decimal" @endif value="{{ is_scalar($q['answer']) ? $q['answer'] : '' }}"></label>@endif
<small class="muted">{{ App\Marks::num($q['marks']) }} {{ Str::plural('mark', (float) $q['marks']) }}</small></section>@endforeach
<div class="cbt-move"><button type="button" class="btn btn-secondary" data-prev><x-icon name="arrow-left"/>Back</button><button type="button" class="btn" data-next>Next<x-icon name="chevron-right"/></button></div></div>
<aside class="card cbt-side"><h2>Questions</h2><div class="cbt-grid">@foreach($questions as $q)<button type="button" class="cbt-n" data-go="{{ $q['n'] }}">{{ $q['n'] }}</button>@endforeach</div><p class="cbt-legend"><span class="is-done">Answered</span><span class="is-flag">Flagged</span></p><p class="cbt-keys muted">Keys: A to E answer, arrows move.</p><button class="btn btn-success" data-hand><x-icon name="check"/>Hand in</button></aside></div></form>
<dialog id="cbt-hand" aria-labelledby="cbt-hand-title"><div class="modal-head"><h2 id="cbt-hand-title">Hand in the test?</h2></div><div class="modal-body"><p data-words></p></div><div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Go back</button><button type="button" class="btn btn-success" data-yes>Hand in</button></div></dialog></div>
@include('questions._math')<script defer src="/cbt.js"></script>
@endsection
