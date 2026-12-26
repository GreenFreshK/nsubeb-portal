@extends('layout')
@section('title', 'Plan by week and day')
@section('body')
{{-- The planner of the e-learning centre (owner request, 26 December 2026): one class and subject, week by week and day by
     day, with a button on each day to add a video, a lesson to read or practice. What is added goes through review as before. --}}
@php
    $days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $states = ['draft' => ['Draft', 'muted'], 'returned' => ['Returned', 'warning'], 'submitted' => ['Waiting for review', 'info'], 'published' => ['Published', 'success'], 'closed' => ['Closed', 'muted']];
    $q = fn (array $more) => http_build_query(['pair' => $pair, 'term' => $term] + $more);
@endphp
<x-page-header title="Plan by week and day" subtitle="Each day of the scheme, with its videos, lessons to read and practice. Press a button to add what is missing.">
<x-button href="/content" variant="secondary" icon="arrow-left">My content</x-button><x-button href="/content/review" variant="secondary" icon="check-check">Review and publish</x-button>
</x-page-header>
<x-card><form method="get" class="ll-filter"><label>Class and subject<select name="pair" data-autosubmit data-searchable>@foreach($pairs as $k => $v)<option value="{{ $k }}" @selected($k === $pair)>{{ $v }}</option>@endforeach</select></label><label>Term<select name="term" data-autosubmit data-plain>@foreach(App\AcademicCalendar::TERM_NAMES as $k => $v)<option value="{{ $k }}" @selected($k === $term)>{{ $v }}</option>@endforeach</select></label><button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>
<ul class="tp-legend"><li><x-icon name="monitor-play"/>Video</li><li><x-icon name="book-open"/>Lesson to read (with its PDFs)</li><li><x-icon name="target"/>Practice</li><li><x-badge type="success">Published</x-badge> learners see it</li></ul>
@forelse($topics->groupBy('week') as $week => $list)
<section class="card tp-week"><div class="tp-week-head"><h2>Week {{ $week }}</h2>@php $all = $list->flatMap(fn ($i) => $items[$i->id] ?? collect()); @endphp<span class="muted">{{ $all->where('kind', 'video')->where('state', 'published')->count() }} videos and {{ $all->where('kind', 'lesson')->where('state', 'published')->count() }} lessons published</span></div>
<div class="tp-days">@foreach($list as $i)@php $have = $items[$i->id] ?? collect(); $practice = $tests->filter(fn ($t) => (int) $t->week === (int) $i->week && (! $t->day || (int) $t->day === (int) $i->day)); @endphp
<article class="tp-day">
<header><span class="tp-dname">{{ $days[$i->day] }}</span></header>
<span class="tp-topic"><strong>{{ $i->topic }}</strong>@if($i->subtopic)<small>{{ $i->subtopic }}</small>@endif</span>
<ul class="tp-have">
@foreach($have->sortByDesc(fn ($x) => $x->kind === 'video') as $x)<li><x-icon :name="$x->kind === 'video' ? 'monitor-play' : 'book-open'"/><a href="/content/{{ $x->kind }}/{{ $x->id }}">{{ $x->title }}</a> <x-badge :type="$states[$x->state][1] ?? 'muted'">{{ $states[$x->state][0] ?? $x->state }}</x-badge>@if($x->kind === 'video' && $x->video_state !== 'ready') <small class="muted">({{ App\LearningItems::VIDEO[$x->video_state] ?? $x->video_state }})</small>@endif</li>@endforeach
@foreach($practice as $t)<li><x-icon name="target"/><a href="/content/test/{{ $t->id }}">{{ $t->title }}</a> <x-badge :type="$states[$t->state][1] ?? 'muted'">{{ $states[$t->state][0] ?? $t->state }}</x-badge></li>@endforeach
@if($have->isEmpty() && $practice->isEmpty())<li class="muted">Nothing yet for this day</li>@endif
</ul>
<footer>
<a class="btn btn-primary btn-sm" href="/content/video/new?{{ $q(['item' => $i->id]) }}"><x-icon name="plus"/>Video</a>
@if($have->where('kind', 'lesson')->isEmpty())<a class="btn btn-secondary btn-sm" href="/content/lesson/new?{{ $q(['item' => $i->id]) }}"><x-icon name="plus"/>Reading</a>@endif
<a class="btn btn-secondary btn-sm" href="/cbt/tests/new?scope=central&amp;kind=practice&amp;pair={{ $pair }}&amp;week={{ $i->week }}&amp;day={{ $i->day }}"><x-icon name="plus"/>Practice</a>
</footer>
</article>@endforeach</div></section>
@empty<x-card><x-empty icon="calendar" title="No scheme for this term yet">Enter the weeks and days of the scheme first, on the page Schemes of work.</x-empty></x-card>@endforelse
@endsection
