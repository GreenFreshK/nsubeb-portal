@extends('layout')
@section('title', $x->title.' · '.$subject->name)
@section('body')
@php
    $days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $length = fn ($i) => $i->kind === 'video' ? ($i->seconds ? intdiv((int) $i->seconds, 60).':'.str_pad((string) ((int) $i->seconds % 60), 2, '0', STR_PAD_LEFT) : 'Video') : ($i->minutes ?: 1).' min';
    $pct = $all->count() ? intdiv($done * 100, $all->count()) : 0;
    $mine = $plans[$x->root_id] ?? collect();
    $isVideo = $x->kind === 'video';
    $files = fn ($i) => json_decode($i->files ?? '[]', true) ?: [];
    $pdfs = $readings->sum(fn ($i) => count($files($i))) + $plans->flatten(1)->whereNotNull('file_id')->count();
    $vDone = $videos->filter(fn ($i) => $state[$i->root_id]->completed_at ?? null)->count();
    $rDone = $readings->filter(fn ($i) => $state[$i->root_id]->completed_at ?? null)->count();
    $byDay = fn ($c) => $c->groupBy(fn ($i) => (int) ($i->day ?? 0))->sortKeys();
    $dayName = fn ($d) => $d ? $days[$d] : 'Any day of the week';
    $tab = request('tab', $note ? 'teacher' : ($isVideo ? 'videos' : 'reading'));
    $isVideo = $isVideo && ! $note;
@endphp
{{-- Everything inside .cs is swapped in place when the next video starts, so it keeps playing without a new page. --}}
<div class="cs" data-course="/learn/course/{{ $subject->id }}/{{ $term }}">
<header class="cs-head"><a href="/learn" class="ln-back"><x-icon name="arrow-left"/>My subjects</a>
<div class="cs-title"><h1>{{ $subject->name }}</h1><p class="muted">{{ App\AcademicCalendar::TERM_NAMES[$term] }} · {{ $weeks->keys()->merge($reads->keys())->unique()->count() }} weeks · {{ $videos->count() }} {{ Str::plural('video', $videos->count()) }} · {{ $readings->count() }} {{ Str::plural('lesson', $readings->count()) }} to read</p></div>
@if(count($terms) > 1)<nav class="cs-terms" aria-label="Terms">@foreach($terms as $tn)<a href="/learn/course/{{ $subject->id }}/{{ $tn }}" @if($tn === $term) aria-current="page" @endif>{{ App\AcademicCalendar::TERM_NAMES[$tn] }}</a>@endforeach</nav>@endif
<div class="cs-done ln-bar"><progress max="100" value="{{ $pct }}" aria-label="Course done"></progress><span>{{ $pct }}% done · {{ $done }} of {{ $all->count() }}</span></div></header>

<div class="cs-grid">
<section class="cs-main" aria-label="{{ $x->title }}">
@if($note)
<article class="card cs-item cs-read cs-note">
<div class="cs-item-head"><span class="cs-kind"><x-icon name="notebook-pen"/>From your teacher · {{ $at + 1 }} of {{ $notes->count() }} · Week {{ $note->week }}@if($note->day) · {{ $days[$note->day] }}@endif</span><h2>{{ $note->title }}</h2>
<p class="muted">Written by {{ $note->by }} for your class</p>
<div class="page-actions"><button type="button" class="btn btn-secondary btn-sm" data-print><x-icon name="printer"/>Print</button><a class="btn btn-secondary btn-sm" href="{{ $link($note->root) }}"><x-icon name="book-open"/>Open the lesson</a></div></div>
@if($note->file_id)<div class="cs-files no-print"><a class="cs-file is-teacher" href="/learn/read/{{ $note->file_id }}"><x-icon name="file-text"/><span><strong>{{ $note->file_name }}</strong><small>Lesson plan from {{ $note->by }} · read it here</small></span><x-icon name="eye"/></a></div>@endif
<div class="rich ln-body">{!! $note->body !!}</div>
</article>
<nav class="cs-steps cs-steps-big" aria-label="Previous and next note">@if($prev)<a class="btn btn-secondary" href="{{ $link($prev) }}"><x-icon name="arrow-left"/>Previous</a>@else<span></span>@endif
@if($next)<a class="btn btn-primary" href="{{ $link($next) }}">Next: {{ Str::limit($next->title, 32) }}<x-icon name="arrow-right"/></a>@else<span class="cs-badge is-done"><x-icon name="circle-check"/>You have read all your teacher's notes</span>@endif</nav>
@elseif($isVideo)
<div class="cs-stage">@if($player)<div class="vd-frame">@if(App\Bunny::direct($x->video_id))<video id="video-frame" src="{{ $player }}" data-root="{{ App\Impersonation::active() ? '' : $x->root_id }}" @if($next) data-next="{{ $link($next) }}&auto=1" data-next-title="{{ $next->title }}" @endif title="{{ $x->title }}" controls playsinline preload="metadata"></video>@else<iframe id="video-frame" src="{{ $player }}" data-root="{{ App\Impersonation::active() ? '' : $x->root_id }}" @if($next) data-next="{{ $link($next) }}&auto=1" data-next-title="{{ $next->title }}" @endif title="{{ $x->title }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif</div>
@else<x-empty icon="video" title="The video is not ready yet">Read the words below for now. Come back later for the video.</x-empty>@endif
<div id="cs-nowplaying" class="cs-nowplaying" hidden role="status"></div></div>
@if(! $next)<div id="cs-upnext" class="cs-upnext" hidden role="status"><span>Well done!</span><strong>You watched the last video of this course.</strong>
<div class="page-actions">@if($readings->isNotEmpty())<a class="btn btn-primary" href="{{ $link($readings->first()) }}"><x-icon name="book-open"/>Reading and PDFs</a>@endif @if($tests->isNotEmpty())<a class="btn btn-secondary" href="?tab=practice&amp;item={{ $x->kind }}-{{ $x->root_id }}"><x-icon name="target"/>Practise now</a>@endif</div></div>@endif

<div class="cs-bar">
<div class="cs-bar-text"><span class="cs-kind"><x-icon name="video"/>Video {{ $at + 1 }} of {{ $videos->count() }} · Week {{ $x->week }}@if($x->day) · {{ $days[$x->day] }}@endif</span><h2>{{ $x->title }}</h2>
@if($topics[$x->item_id] ?? null)<p class="muted">{{ $topics[$x->item_id]->topic }}@if($topics[$x->item_id]->subtopic) · {{ $topics[$x->item_id]->subtopic }}@endif</p>@endif</div>
<div class="cs-bar-state" id="video-state">@if($p->completed_at)<span class="cs-badge is-done"><x-icon name="circle-check"/>Watched</span>@else<span class="cs-badge"><x-icon name="play"/>{{ $p->percent }}% watched</span>@endif</div>
</div>
@if($player)<div id="video-progress" class="ln-bar"><progress max="100" value="{{ $p->percent }}" aria-label="Watched"></progress><span>{{ $p->completed_at ? 'Watched. Well done!' : 'Watch to the end to finish it. The next video starts by itself.' }}</span></div>@endif
<nav class="cs-steps" aria-label="Previous and next video">@if($prev)<a class="btn btn-secondary btn-sm" href="{{ $link($prev) }}"><x-icon name="arrow-left"/>Previous video</a>@else<span></span>@endif
<form method="post" action="/learn/{{ $x->kind }}/{{ $x->root_id }}">@csrf<button class="btn btn-secondary btn-sm {{ $p->bookmarked ? 'ln-saved' : '' }}" name="action" value="bookmark" aria-pressed="{{ $p->bookmarked ? 'true' : 'false' }}"><x-icon name="bookmark"/>{{ $p->bookmarked ? 'Bookmarked' : 'Bookmark' }}</button></form>
@if($next)<a class="btn btn-primary btn-sm" href="{{ $link($next) }}&amp;auto=1">Next video<x-icon name="arrow-right"/></a>@else<span></span>@endif</nav>
@if($player && $keep)<div class="cs-keep no-print" data-video-keep="/learn/video/{{ $x->root_id }}/offline" data-days="{{ $keep }}" data-title="{{ $x->title }}"><button type="button" class="btn btn-secondary btn-sm" data-keep-save><x-icon name="download"/>Download to watch without internet</button><button type="button" class="btn btn-secondary btn-sm" data-keep-remove hidden><x-icon name="x"/>Remove from this device</button><progress max="100" value="0" hidden aria-label="Downloaded"></progress><span class="muted" data-keep-words>Keep it on this device for up to {{ $keep }} {{ $keep === 1 ? 'day' : 'days' }}.</span></div>@endif
@if($x->objectives || trim(strip_tags((string) $x->body)) || $x->transcript)
<article class="card cs-item">
@if($x->objectives)<div class="ln-goals"><strong>By the end you can:</strong><ul>@foreach(array_filter(array_map('trim', explode("\n", $x->objectives))) as $o)<li>{{ $o }}</li>@endforeach</ul></div>@endif
<div class="rich ln-body">{!! $x->body !!}</div>@if($x->transcript)<details @if(! $player) open @endif><summary>Read the words of the video</summary><p>{!! nl2br(e($x->transcript)) !!}</p></details>@endif
</article>@endif
@if($week->isNotEmpty())<section class="card cs-alongside"><h2><x-icon name="book-open"/>To read this week</h2><ul>@foreach($week as $i)<li><a href="{{ $link($i) }}">@if($state[$i->root_id]->completed_at ?? null)<x-icon name="circle-check"/>@else<x-icon name="book-open"/>@endif<span>{{ $i->title }}<small>{{ $length($i) }}@if(count($files($i))) · {{ count($files($i)) }} PDF @endif</small></span></a></li>@endforeach</ul></section>@endif

@else
<article class="card cs-item cs-read">
<div class="cs-item-head"><span class="cs-kind"><x-icon name="book-open"/>Lesson {{ $at + 1 }} of {{ $readings->count() }} · Week {{ $x->week }}@if($x->day) · {{ $days[$x->day] }}@endif</span><h2>{{ $x->title }}</h2>
@if($topics[$x->item_id] ?? null)<p class="muted">{{ $topics[$x->item_id]->topic }}@if($topics[$x->item_id]->subtopic) · {{ $topics[$x->item_id]->subtopic }}@endif</p>@endif
<div class="page-actions"><form method="post" action="/learn/{{ $x->kind }}/{{ $x->root_id }}">@csrf<button class="btn btn-secondary btn-sm {{ $p->bookmarked ? 'ln-saved' : '' }}" name="action" value="bookmark" aria-pressed="{{ $p->bookmarked ? 'true' : 'false' }}"><x-icon name="bookmark"/>{{ $p->bookmarked ? 'Bookmarked' : 'Bookmark' }}</button></form><button type="button" class="btn btn-secondary btn-sm" data-print><x-icon name="printer"/>Print</button></div></div>
@if($files($x) || $mine->whereNotNull('file_id')->isNotEmpty())<div class="cs-files no-print">
@foreach($files($x) as $f)<a class="cs-file" href="/learn/read/{{ $f['id'] }}"><x-icon name="file-text"/><span><strong>{{ $f['name'] }}</strong><small>PDF · read it here</small></span><x-icon name="eye"/></a>@endforeach
@foreach($mine->whereNotNull('file_id') as $s)<a class="cs-file is-teacher" href="/learn/read/{{ $s->file_id }}"><x-icon name="file-text"/><span><strong>{{ $s->file_name }}</strong><small>Lesson plan from {{ $s->by }} · read it here</small></span><x-icon name="eye"/></a>@endforeach
</div>@endif
@if($x->objectives)<div class="ln-goals"><strong>By the end you can:</strong><ul>@foreach(array_filter(array_map('trim', explode("\n", $x->objectives))) as $o)<li>{{ $o }}</li>@endforeach</ul></div>@endif
<div class="rich ln-body">{!! $x->body !!}</div>
<div class="ln-finish no-print">@if($p->completed_at)<p><x-icon name="circle-check"/>You finished this lesson on {{ date('j M Y', strtotime($p->completed_at)) }}.</p>@if($next)<x-button href="{{ $link($next) }}" icon="arrow-right">Next lesson: {{ $next->title }}</x-button>@endif
@else<form method="post" action="/learn/lesson/{{ $x->root_id }}" data-offline="Lesson: {{ $x->title }}">@csrf<button class="btn btn-success"><x-icon name="check"/>I have finished this lesson</button><input type="hidden" name="action" value="complete"></form>@endif</div>
</article>
@foreach($notes->where('root_id', $x->root_id) as $n)<a class="card cs-teacher-link" href="{{ $link($n) }}"><x-icon name="notebook-pen"/><span><strong>Your teacher wrote notes on this lesson</strong><small>{{ $n->by }}</small></span><x-icon name="arrow-right"/></a>@endforeach
<nav class="cs-steps" aria-label="Previous and next lesson">@if($prev)<a class="btn btn-secondary btn-sm" href="{{ $link($prev) }}"><x-icon name="arrow-left"/>Previous lesson</a>@else<span></span>@endif
@if($weekVideos->isNotEmpty())<a class="btn btn-secondary btn-sm" href="{{ $link($weekVideos->first()) }}"><x-icon name="play"/>Videos of week {{ $x->week }}</a>@endif
@if($next)<a class="btn btn-primary btn-sm" href="{{ $link($next) }}">Next lesson<x-icon name="arrow-right"/></a>@else<span></span>@endif</nav>
@endif
</section>

<aside class="cs-side" aria-label="Course content">
<div class="cs-tabs" role="tablist" aria-label="Course content">
<button type="button" role="tab" id="tab-videos" aria-controls="pane-videos" aria-selected="{{ $tab === 'videos' ? 'true' : 'false' }}" data-tab="videos"><x-icon name="play"/>Videos<small>{{ $vDone }}/{{ $videos->count() }}</small></button>
<button type="button" role="tab" id="tab-reading" aria-controls="pane-reading" aria-selected="{{ $tab === 'reading' ? 'true' : 'false' }}" data-tab="reading"><x-icon name="file-text"/>Reading<small>{{ $rDone }}/{{ $readings->count() }}</small></button>
@if($notes->isNotEmpty())<button type="button" role="tab" id="tab-teacher" aria-controls="pane-teacher" aria-selected="{{ $tab === 'teacher' ? 'true' : 'false' }}" data-tab="teacher"><x-icon name="notebook-pen"/>My teacher<small>{{ $notes->count() }}</small></button>@endif
<button type="button" role="tab" id="tab-practice" aria-controls="pane-practice" aria-selected="{{ $tab === 'practice' ? 'true' : 'false' }}" data-tab="practice"><x-icon name="target"/>Practice<small>{{ $tests->count() }}</small></button>
</div>

<div class="cs-pane" id="pane-videos" role="tabpanel" aria-labelledby="tab-videos" @if($tab !== 'videos') hidden @endif>
@forelse($weeks as $w)<details class="cs-week" @if($w->week === (int) $x->week || ! $isVideo && $loop->first) open @endif><summary><strong>Week {{ $w->week }}</strong><small>{{ $w->done }} of {{ $w->items->count() }} watched · {{ max(1, $w->minutes) }} min</small></summary>
@foreach($byDay($w->items) as $d => $list)<p class="cs-day">{{ $dayName($d) }}</p><ol class="cs-list">@foreach($list as $i)@php $isDone = $state[$i->root_id]->completed_at ?? null; $here = $isVideo && (int) $i->root_id === (int) $x->root_id; @endphp
<li><a href="{{ $link($i) }}" @class(['is-done' => $isDone]) @if($here) aria-current="true" @endif data-root="{{ $i->root_id }}"><x-icon :name="$isDone ? 'circle-check' : ($here ? 'play' : 'monitor-play')"/><span><span class="cs-name">{{ $i->title }}</span><small>{{ $length($i) }}{{ $isDone ? ' · Watched' : (($state[$i->root_id]->percent ?? 0) > 0 ? ' · '.$state[$i->root_id]->percent.'% watched' : '') }}</small></span></a></li>@endforeach</ol>@endforeach</details>
@empty<p class="muted">No videos for this subject yet.</p>@endforelse
</div>

<div class="cs-pane" id="pane-reading" role="tabpanel" aria-labelledby="tab-reading" @if($tab !== 'reading') hidden @endif>
@if($pdfs)<p class="cs-pane-note"><x-icon name="file-text"/>{{ $pdfs }} {{ Str::plural('PDF', $pdfs) }} to read in the portal</p>@endif
@forelse($reads as $w)<details class="cs-week" @if($w->week === (int) $x->week || $isVideo && $loop->first) open @endif><summary><strong>Week {{ $w->week }}</strong><small>{{ $w->done }} of {{ $w->items->count() }} read</small></summary>
@foreach($byDay($w->items) as $d => $list)<p class="cs-day">{{ $dayName($d) }}</p><ol class="cs-list">@foreach($list as $i)@php $isDone = $state[$i->root_id]->completed_at ?? null; $here = ! $isVideo && ! $note && (int) $i->root_id === (int) $x->root_id; @endphp
<li><a href="{{ $link($i) }}" @class(['is-done' => $isDone]) @if($here) aria-current="true" @endif><x-icon :name="$isDone ? 'circle-check' : 'book-open'"/><span><span class="cs-name">{{ $i->title }}</span><small>{{ $length($i) }} to read{{ $isDone ? ' · Finished' : '' }}</small></span></a>
@foreach($files($i) as $f)<a class="cs-res" href="/learn/read/{{ $f['id'] }}"><x-icon name="file-text"/><span>{{ $f['name'] }}</span></a>@endforeach
@foreach($plans[$i->root_id] ?? [] as $s)@if($s->file_id)<a class="cs-res" href="/learn/read/{{ $s->file_id }}"><x-icon name="file-text"/><span>Lesson plan from your teacher</span></a>@endif @endforeach</li>@endforeach</ol>@endforeach</details>
@empty<p class="muted">No lessons to read for this subject yet.</p>@endforelse
</div>

@if($notes->isNotEmpty())<div class="cs-pane" id="pane-teacher" role="tabpanel" aria-labelledby="tab-teacher" @if($tab !== 'teacher') hidden @endif>
<p class="cs-pane-note"><x-icon name="notebook-pen"/>Notes your teacher wrote for your class</p>
@foreach($notes->groupBy('week') as $w => $wl)<details class="cs-week" @if($note ? (int) $w === $note->week : $loop->first) open @endif><summary><strong>Week {{ $w }}</strong><small>{{ $wl->count() }} {{ Str::plural('note', $wl->count()) }}</small></summary>
@foreach($byDay($wl) as $d => $list)<p class="cs-day">{{ $dayName($d) }}</p><ol class="cs-list">@foreach($list as $n)<li><a href="{{ $link($n) }}" @if($note && $note->id === $n->id) aria-current="true" @endif><x-icon name="notebook-pen"/><span><span class="cs-name">{{ $n->title }}</span><small>{{ $n->by }}{{ $n->file_id ? ' · PDF' : '' }}</small></span></a></li>@endforeach</ol>@endforeach</details>@endforeach
</div>@endif

<div class="cs-pane" id="pane-practice" role="tabpanel" aria-labelledby="tab-practice" @if($tab !== 'practice') hidden @endif>
@forelse($tests->groupBy(fn ($t) => (int) $t->week)->sortKeys() as $w => $wl)<details class="cs-week" @if((int) $w === (int) $x->week || $loop->first) open @endif><summary><strong>{{ $w ? 'Week '.$w : 'Whole term' }}</strong><small>{{ $wl->count() }} practice</small></summary>
@foreach($byDay($wl) as $d => $list)<p class="cs-day">{{ $w ? $dayName($d) : 'Any time' }}</p>@foreach($list as $t)@php $rec = $record[$t->id] ?? null; @endphp<div class="cs-try">
<div><strong>{{ $t->title }}</strong><small>{{ $t->minutes ? $t->minutes.' minutes' : 'No time limit' }}@if(($rec['best'] ?? null) !== null) · Best {{ $rec['best'] }}% @endif</small></div>
<form method="post" action="/learn/test/{{ $t->id }}/start">@csrf<button class="btn btn-primary btn-sm"><x-icon name="play"/>{{ ($rec['open'] ?? null) ? 'Continue' : ($rec ? 'Try again' : 'Start') }}</button></form></div>@endforeach @endforeach</details>
@empty<p class="muted">No practice for this subject yet.</p>@endforelse
@if($tests->isNotEmpty())<p class="cs-pane-note"><x-icon name="info"/>Practice never goes into your results. Try as often as you like.</p>@endif
</div>
</aside>
</div>
</div>
@if($isVideo && $player)<script defer src="/vendor/playerjs/player-0.1.0.min.js"></script>@endif<script defer src="/lesson.js?v={{ filemtime(public_path('lesson.js')) }}"></script>
@include('questions._math')
@endsection
