@extends('layout')
@section('title', 'Your result')
@section('body')
<section class="lh-done {{ $shows && $percent >= $t->pass_mark ? 'is-pass' : '' }}"><p class="lh-over">{{ $subject }}</p><h1>{{ $t->title }}</h1>
@if($shows)<p class="lh-score"><strong>{{ App\Marks::num($a->score) }}</strong> of {{ App\Marks::num($a->maximum) }}</p><p class="lh-percent">{{ App\Marks::num(round($percent, 1)) }}%@if($grade) · {{ $grade['grade'] }}{{ ($grade['remark'] ?? '') ? ', '.$grade['remark'] : '' }}@endif</p><p>{{ $percent >= $t->pass_mark ? 'Well done! You passed.' : 'Keep going. Read the topic again and try some more.' }}</p>
@else<p class="lh-percent">Handed in</p><p>Your teacher will release the scores later.</p>@endif
@if($a->automatic)<p>The time was over, so your saved answers were handed in for you.</p>@endif
<p class="lh-streak"><x-icon name="flame"/>{{ $streak['current'] }} {{ Str::plural('day', $streak['current']) }} in a row</p>
<div class="page-actions">@if($again)<form method="post" action="/learn/test/{{ $t->id }}/start">@csrf<button class="btn"><x-icon name="rotate-ccw"/>Try again</button></form>@endif<x-button href="{{ $t->kind === 'practice' ? '/learn/practice' : '/cbt' }}" variant="secondary">{{ $t->kind === 'practice' ? 'More practice' : 'My tests' }}</x-button><x-button href="/learn" variant="secondary">My learning</x-button></div></section>
@if($topics)<section class="card"><h2>Topics</h2><ul class="lh-topics">@foreach($topics as $name => $x)@php $share = $x['of'] > 0 ? round($x['got'] * 100 / $x['of']) : 0; @endphp<li><span>{{ $name }}<small class="muted">{{ App\Marks::num($x['got']) }} of {{ App\Marks::num($x['of']) }}</small></span><progress max="100" value="{{ $share }}" aria-label="{{ $name }}"></progress><b>{{ $share }}%</b></li>@endforeach</ul></section>@endif
@if($review)<h2 class="lh-h">Look at your answers</h2>@foreach($review as $q)<section class="card rv {{ $q['right'] ? 'is-right' : 'is-wrong' }}"><div class="cbt-top"><h3>Question {{ $q['n'] }}</h3><span class="rv-mark"><x-icon :name="$q['right'] ? 'circle-check' : 'x'"/>{{ $q['right'] ? 'Correct' : ($q['answer'] === null ? 'Not answered' : 'Not correct') }}</span></div>
<div class="rich">{!! $q['body'] !!}</div>@if($q['image'])<img class="qz-pic" src="/learn/file/{{ $q['image'] }}" alt="{{ $alts[$q['image']] ?? '' }}" loading="lazy">@endif
@if($q['options'])<ol class="qz-options">@foreach($q['options'] as $k => $o)@php $ok = in_array($o['key'], $q['answers']); $mine = in_array($o['key'], (array) $q['answer'], true); @endphp<li @class(['is-right' => $ok, 'is-wrong' => $mine && ! $ok])><b>{{ App\Questions::LETTERS[$k] ?? $k + 1 }}</b><span class="rich">{!! $o['text'] !!}</span>@if($o['image'] ?? null)<img class="qz-pic" src="/learn/file/{{ $o['image'] }}" alt="{{ $alts[$o['image']] ?? '' }}" loading="lazy">@endif @if($ok || $mine)<small>{{ $ok ? ($mine ? 'Your answer, correct' : 'Correct answer') : 'Your answer' }}</small>@endif</li>@endforeach</ol>
@else<p><strong>Your answer:</strong> {{ $q['answer'] ?? 'none' }}</p><p><strong>Correct answer:</strong> {!! $q['key'] !!}</p>@endif
@if($q['explanation'])<div class="qz-why"><strong>Why</strong><div class="rich">{!! $q['explanation'] !!}</div></div>@endif</section>@endforeach @endif
@include('questions._math')
@endsection
