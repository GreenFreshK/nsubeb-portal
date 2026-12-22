@extends('layout')
@section('title', $x->title.' · '.$subject->name)
@section('body')
@php
    $days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $length = fn ($i) => $i->kind === 'video' ? ($i->seconds ? intdiv((int) $i->seconds, 60).':'.str_pad((string) ((int) $i->seconds % 60), 2, '0', STR_PAD_LEFT) : 'Video') : ($i->minutes ?: 1).' min';
    $pct = $all->count() ? intdiv($done * 100, $all->count()) : 0;
    $mine = $plans[$x->root_id] ?? collect();
@endphp
<div class="cs">
<header class="cs-head"><a href="/learn/lessons" class="ln-back"><x-icon name="arrow-left"/>My courses</a>
<div class="cs-title"><h1>{{ $subject->name }}</h1><p class="muted">{{ App\AcademicCalendar::TERM_NAMES[$term] }} · {{ $weeks->count() }} {{ Str::plural('week', $weeks->count()) }}</p></div>
<div class="cs-done ln-bar"><progress max="100" value="{{ $pct }}" aria-label="Course done"></progress><span>{{ $done }} of {{ $all->count() }} done</span></div></header>

<div class="cs-grid">
<section class="cs-main" aria-label="{{ $x->title }}">
@if($x->kind === 'video')
<div class="cs-stage">@if($player)<div class="vd-frame"><iframe id="video-frame" src="{{ $player }}" data-root="{{ App\Impersonation::active() ? '' : $x->root_id }}" @if($next) data-next="{{ $link($next) }}&auto=1" data-next-title="{{ $next->title }}" @endif title="{{ $x->title }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
<script defer src="/vendor/playerjs/player-0.1.0.min.js"></script><script defer src="/lesson.js"></script>
@else<x-empty icon="video" title="The video is not ready yet">Read the words below for now. Come back later for the video.</x-empty>@endif</div>
@if($next)<div id="cs-upnext" class="cs-upnext" hidden role="status"><span>Up next</span><strong>{{ $next->title }}</strong><small data-count>Starting in 5 seconds</small>
<div class="page-actions"><a class="btn btn-primary" href="{{ $link($next) }}&auto=1"><x-icon name="play"/>Play now</a><button type="button" class="btn btn-secondary" data-stay>Stay here</button></div></div>@endif
@endif

<nav class="cs-steps" aria-label="Previous and next">@if($prev)<a class="btn btn-secondary btn-sm" href="{{ $link($prev) }}"><x-icon name="arrow-left"/>Previous</a>@else<span></span>@endif
<span class="cs-where">Week {{ $x->week }}@if($x->day) · {{ $days[$x->day] }}@endif</span>
@if($next)<a class="btn btn-primary btn-sm" href="{{ $link($next) }}">Next<x-icon name="arrow-right"/></a>@else<span></span>@endif</nav>

<article class="card cs-item">
<div class="cs-item-head"><span class="cs-kind">@if($x->kind === 'video')<x-icon name="video"/>Video @else<x-icon name="book-open"/>Lesson to read @endif</span><h2>{{ $x->title }}</h2>
@if($topics[$x->item_id] ?? null)<p class="muted">{{ $topics[$x->item_id]->topic }}@if($topics[$x->item_id]->subtopic) · {{ $topics[$x->item_id]->subtopic }}@endif</p>@endif
<div class="page-actions"><form method="post" action="/learn/{{ $x->kind }}/{{ $x->root_id }}">@csrf<button class="btn btn-secondary btn-sm {{ $p->bookmarked ? 'ln-saved' : '' }}" name="action" value="bookmark" aria-pressed="{{ $p->bookmarked ? 'true' : 'false' }}"><x-icon name="bookmark"/>{{ $p->bookmarked ? 'Bookmarked' : 'Bookmark' }}</button></form>@if($x->kind === 'lesson')<button type="button" class="btn btn-secondary btn-sm" data-print><x-icon name="printer"/>Print</button>@endif</div></div>
@if($x->objectives)<div class="ln-goals"><strong>By the end you can:</strong><ul>@foreach(array_filter(array_map('trim', explode("\n", $x->objectives))) as $o)<li>{{ $o }}</li>@endforeach</ul></div>@endif
@if($x->kind === 'video')
@if($player && $keep)<div class="cs-keep no-print" data-video-keep="/learn/video/{{ $x->root_id }}/offline" data-days="{{ $keep }}" data-title="{{ $x->title }}"><button type="button" class="btn btn-secondary btn-sm" data-keep-save><x-icon name="download"/>Download to watch without internet</button><button type="button" class="btn btn-secondary btn-sm" data-keep-remove hidden><x-icon name="x"/>Remove from this device</button><progress max="100" value="0" hidden aria-label="Downloaded"></progress><span class="muted" data-keep-words>Keep it on this device for up to {{ $keep }} {{ $keep === 1 ? 'day' : 'days' }}.</span></div>@endif
@if($player)<div id="video-progress" class="ln-bar"><progress max="100" value="{{ $p->percent }}" aria-label="Watched"></progress><span>{{ $p->completed_at ? 'Watched. Well done!' : $p->percent.'% watched' }}</span></div>@if(! $p->completed_at)<p class="muted">Watch {{ $need }}% to finish it.</p>@endif @endif
<div class="rich ln-body">{!! $x->body !!}</div>@if($x->transcript)<details @if(! $player) open @endif><summary>Read the words of the video</summary><p>{!! nl2br(e($x->transcript)) !!}</p></details>@endif
@else
<div class="rich ln-body">{!! $x->body !!}</div>
@foreach(json_decode($x->files ?? '[]', true) ?: [] as $f)<p class="no-print"><a href="/learn/file/{{ $f['id'] }}" data-file="pdf"><x-icon name="file-text"/> {{ $f['name'] }} (PDF)</a></p>@endforeach
<div class="ln-finish no-print">@if($p->completed_at)<p><x-icon name="circle-check"/>You finished this lesson on {{ date('j M Y', strtotime($p->completed_at)) }}.</p>@if($next)<x-button href="{{ $link($next) }}" icon="arrow-right">Continue: {{ $next->title }}</x-button>@endif
@else<form method="post" action="/learn/lesson/{{ $x->root_id }}" data-offline="Lesson: {{ $x->title }}">@csrf<button class="btn btn-success" name="action" value="complete"><x-icon name="check"/>I have finished this lesson</button></form>@endif</div>
@endif
</article>

@foreach($mine as $s)<section class="card ln-extra"><h2>From your teacher</h2><div class="rich">{!! $s->body !!}</div>@if($s->file_id)<p class="no-print"><a href="/learn/file/{{ $s->file_id }}" data-file="pdf"><x-icon name="file-text"/> Lesson plan: {{ $s->file_name }}</a></p>@endif<small class="muted">{{ $s->by }}</small></section>@endforeach
</section>

<aside class="cs-side" aria-label="Course content"><h2>Course content</h2>
@foreach($weeks as $w)<details class="cs-week" @if($w->week === (int) $x->week) open @endif><summary><strong>Week {{ $w->week }}</strong><small>{{ $w->done }} of {{ $w->items->count() }} done · {{ max(1, $w->minutes) }} min</small></summary>
<ol class="cs-list">@foreach($w->items as $i)@php $isDone = $state[$i->root_id]->completed_at ?? null; $here = $i->kind === $x->kind && (int) $i->root_id === (int) $x->root_id; @endphp
<li><a href="{{ $link($i) }}" @class(['is-done' => $isDone]) @if($here) aria-current="true" @endif><x-icon :name="$isDone ? 'circle-check' : ($i->kind === 'video' ? 'play' : 'book-open')"/><span><span class="cs-name">{{ $i->title }}</span><small>@if($i->day){{ $days[$i->day] }} · @endif{{ $i->kind === 'video' ? 'Video' : 'Read' }} · {{ $length($i) }}</small></span></a>
@foreach($plans[$i->root_id] ?? [] as $s)@if($s->file_id)<a class="cs-res" href="/learn/file/{{ $s->file_id }}" data-file="pdf"><x-icon name="file-text"/><span>Lesson plan from your teacher</span></a>@endif @endforeach</li>@endforeach
@foreach($w->tests as $t)<li><form method="post" action="/learn/test/{{ $t->id }}/start">@csrf<button class="cs-test"><x-icon name="target"/><span><span class="cs-name">{{ $t->title }}</span><small>Practice</small></span></button></form></li>@endforeach</ol></details>@endforeach
@if($termTests->isNotEmpty())<div class="cs-week cs-practice"><strong>Practice for the term</strong><ol class="cs-list">@foreach($termTests as $t)<li><form method="post" action="/learn/test/{{ $t->id }}/start">@csrf<button class="cs-test"><x-icon name="target"/><span><span class="cs-name">{{ $t->title }}</span><small>{{ $t->minutes ? $t->minutes.' minutes' : 'No time limit' }}</small></span></button></form></li>@endforeach</ol></div>@endif
</aside>
</div>
</div>
@include('questions._math')
@endsection
