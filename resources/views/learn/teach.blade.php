@extends('layout')
@section('title', 'My teaching plan')
@section('body')
{{-- The teacher's planner (owner request, 26 December 2026): the term week by week and day by day, with what SUBEB
     gives for each day and one button to add a note, a lesson plan PDF or practice for the class. --}}
@php $days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']; @endphp
<x-page-header title="My teaching plan" subtitle="Week by week and day by day: what SUBEB gives your class, and what you add for it.">@if($class)<x-button href="/reports/learning/usage?school={{ $class->unit_id }}&class={{ $class->id }}" icon="users">Who used the app today</x-button><x-button href="/reports/learning?school={{ $class->unit_id }}&class={{ $class->id }}" variant="secondary" icon="chart-column">Progress of each learner</x-button>@endif</x-page-header>
@if(! $class)<x-card><x-empty icon="book-open" title="No class yet">Your school has not given you a class and subject this session.</x-empty></x-card>@else
@php $byClass = collect($taught)->groupBy(fn ($x) => $x[0]->id); @endphp
<nav class="tp-switch" aria-label="Class, subject and term">
<div class="tp-class"><x-icon name="school"/><strong>{{ $class->name }}</strong>@if($byClass->count() > 1)<form method="get" class="tp-other"><input type="hidden" name="term" value="{{ $term }}"><select name="for" data-autosubmit data-plain aria-label="Another class">@foreach($byClass as $cid => $list)<option value="{{ collect($taught)->filter(fn ($x) => $x[0]->id === $cid)->keys()->first() }}" @selected($cid === $class->id)>{{ $list->first()[0]->name }}</option>@endforeach</select></form>@endif</div>
<div class="tp-tabs">@foreach($taught as $k => [$c, $s])@if($c->id === $class->id)<a href="?for={{ $k }}&amp;term={{ $term }}" @if($k === $pick) aria-current="page" @endif>{{ $s->name }}</a>@endif @endforeach</div>
<div class="tp-terms"><span class="tp-now"><x-icon name="calendar"/>@if($now){{ $now->name }}, {{ $now->session_name }}@else No current term @endif</span></div>
</nav>
<ul class="tp-legend"><li><x-icon name="monitor-play"/>Video from SUBEB</li><li><x-icon name="book-open"/>Lesson to read from SUBEB</li><li><x-icon name="notebook-pen"/>Your note or lesson plan</li><li><x-icon name="target"/>Practice</li></ul>
@forelse($topics->groupBy('week') as $week => $list)
<section class="card tp-week"><div class="tp-week-head"><h2>Week {{ $week }}</h2><span class="muted">{{ $list->count() }} {{ Str::plural('day', $list->count()) }}</span></div>
<div class="tp-days">@foreach($list as $i)@php
    $have = $items[$i->id] ?? collect(); $root = $roots[$i->id] ?? null; $mine = $root ? ($notes[$root] ?? collect()) : collect();
    $practice = $tests->filter(fn ($t) => (int) $t->week === (int) $i->week && (! $t->day || (int) $t->day === (int) $i->day));
    $done = $diary[$i->id] ?? collect(); $last = $done->last();
@endphp
<article class="tp-day">
<header><span class="tp-dname">{{ $days[$i->day] }}</span>@if($last)<x-badge :type="$last->eligible ? 'success' : 'warning'">{{ $last->name }}</x-badge>@endif</header>
<a class="tp-topic" href="/teach/{{ $class->id }}/{{ $i->id }}"><strong>{{ $i->topic }}</strong>@if($i->subtopic)<small>{{ $i->subtopic }}</small>@endif</a>
<ul class="tp-have">
@foreach($have->where('kind', 'video') as $v)<li><x-icon name="monitor-play"/>{{ $v->title }}</li>@endforeach
@foreach($have->where('kind', 'lesson') as $l)<li><x-icon name="book-open"/>{{ $l->title }}</li>@endforeach
@foreach($mine as $n)<li class="is-mine"><x-icon name="notebook-pen"/>{{ $n->file_id ? 'Your lesson plan (PDF)' : Str::limit(trim(strip_tags((string) $n->body)), 40) }}</li>@endforeach
@foreach($practice as $t)<li class="{{ $t->scope === 'school' ? 'is-mine' : '' }}"><x-icon name="target"/>{{ $t->title }}@if($t->state !== 'published') <small>({{ $t->state }})</small>@endif</li>@endforeach
@if($have->isEmpty() && $mine->isEmpty() && $practice->isEmpty())<li class="muted">Nothing yet</li>@endif
</ul>
<footer>
@if($root)<x-modal-button label="+ Note or PDF" :title="'Add for '.$days[$i->day].': '.$i->topic"><form method="post" action="/teach/{{ $class->id }}/{{ $i->id }}" enctype="multipart/form-data">@csrf<input type="hidden" name="action" value="supplement">
<p class="muted">Your learners in {{ $class->name }} see it under "My teacher", on {{ $days[$i->day] }} of week {{ $week }}. The SUBEB lesson is not changed.</p>
<label>Note for your learners<textarea name="body" rows="6" maxlength="10000" placeholder="Examples from our town, a short summary, homework…"></textarea></label>
<label>Or a lesson plan or worksheet (PDF)<input type="file" name="file" accept="application/pdf"></label>
<label>Why your class needs this<input name="reason" required minlength="5" maxlength="240" placeholder="e.g. Local examples help my class"></label>
<div class="page-actions"><button class="btn btn-primary"><x-icon name="plus"/>Add for my class</button></div></form></x-modal-button>
@else<span class="tp-wait" title="A note is added to the SUBEB lesson of the day">Waiting for the SUBEB lesson</span>@endif
<a class="btn btn-secondary btn-sm" href="/cbt/tests/new?kind=practice&amp;pair={{ $class->level }}-{{ $subject->id }}&amp;unit={{ $class->unit_id }}&amp;week={{ $i->week }}&amp;day={{ $i->day }}"><x-icon name="target"/>Practice</a>
</footer>
</article>@endforeach</div></section>
@empty<x-card><x-empty icon="calendar" title="No topics yet">SUBEB has not entered the scheme of this term yet.</x-empty></x-card>@endforelse @endif
@endsection
