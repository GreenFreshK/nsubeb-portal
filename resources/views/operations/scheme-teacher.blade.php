@extends('layout')
@section('title', 'Scheme of work')
@section('body')
{{-- The NSUBEB scheme of the teacher's class and subject (owner request, 26 December 2026): the term week by week and day
     by day, and a tick for each week the class has completed. Schemes are written at headquarters, not here. --}}
@php
    $days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $byClass = collect($taught)->groupBy(fn ($x) => $x[0]->id);
    $total = $weeks->count();
    $finished = $weeks->keys()->filter(fn ($w) => isset($done[$w]))->count();
@endphp
<x-page-header title="Scheme of work" :subtitle="'The NSUBEB scheme for '.$class->name.', '.$subject->name.'. Add a note for your learners on each day, then mark the week as completed.'"/>
<nav class="tp-switch" aria-label="Class, subject and term">
<div class="tp-class"><x-icon name="school"/><strong>{{ $class->name }}</strong><span class="muted">{{ $session }}</span>@if($byClass->count() > 1)<form method="get" class="tp-other"><input type="hidden" name="term" value="{{ $term }}"><select name="for" data-autosubmit data-plain aria-label="Another class">@foreach($byClass as $cid => $list)<option value="{{ collect($taught)->filter(fn ($x) => $x[0]->id === $cid)->keys()->first() }}" @selected($cid === $class->id)>{{ $list->first()[0]->name }}</option>@endforeach</select></form>@endif</div>
<div class="tp-tabs">@foreach($taught as $k => [$c, $s])@if($c->id === $class->id)<a href="?for={{ $k }}&amp;term={{ $term }}" @if($k === $pick) aria-current="page" @endif>{{ $s->name }}</a>@endif @endforeach</div>
<div class="tp-terms"><span class="tp-now"><x-icon name="calendar"/>@if($now){{ $now->name }}, {{ $now->session_name }}@else No current term @endif</span></div>
</nav>
@if($weeks->isEmpty())<x-card><x-empty icon="calendar" title="No scheme for this term yet">NSUBEB has not published the scheme of {{ $subject->name }} for {{ App\AcademicCalendar::TERM_NAMES[$term] }} yet.</x-empty></x-card>
@else
<section class="card sw-sum"><div><strong>{{ $finished }} of {{ $total }} {{ Str::plural('week', $total) }} completed</strong><span class="muted">{{ App\AcademicCalendar::TERM_NAMES[$term] }}{{ isset($terms[$term]) && $terms[$term]->starts ? ', '.date('j M', strtotime($terms[$term]->starts)).' to '.date('j M Y', strtotime($terms[$term]->ends)) : '' }}</span></div><progress max="{{ $total }}" value="{{ $finished }}" aria-label="Weeks completed"></progress></section>
@foreach($weeks as $week => $list)@php
    $isDone = $done[$week] ?? null;
    $needs = $list->filter(fn ($i) => $day[$i->id]['root']);
    $have = $needs->filter(fn ($i) => $day[$i->id]['notes']->isNotEmpty());
    $ready = $needs->isNotEmpty() && $have->count() === $needs->count();
@endphp
<section @class(['card', 'sw-week', 'is-done' => $isDone])>
<header class="sw-head"><div><h2>Week {{ $week }}</h2><small class="muted">{{ $have->count() }} of {{ $needs->count() }} {{ Str::plural('day', $needs->count()) }} with a note for your learners</small></div>
<form method="post" action="/curriculum/week" class="sw-tick">@csrf<input type="hidden" name="for" value="{{ $pick }}"><input type="hidden" name="term" value="{{ $term }}"><input type="hidden" name="week" value="{{ $week }}"><input type="hidden" name="done" value="{{ $isDone ? 0 : 1 }}">
<label @class(['check', 'is-off' => ! $isDone && ! $ready]) @if(! $isDone && ! $ready) title="Add a note for each day first" @endif><input type="checkbox" data-autosubmit @checked($isDone) @disabled(! $isDone && ! $ready)><span>{{ $isDone ? 'Completed' : ($ready ? 'Mark as completed' : 'Add the notes first') }}</span></label>@if($isDone)<small class="muted">{{ date('j M Y', strtotime($isDone->done_at)) }} · {{ $isDone->by }}</small>@endif</form></header>
<ol class="sw-days">@foreach($list as $i)@php $d = $day[$i->id]; @endphp<li @class(['has-note' => $d['notes']->isNotEmpty()])><span class="tp-dname">{{ $days[$i->day] }}</span><span><strong>{{ $i->topic }}</strong>@if($i->subtopic)<small>{{ $i->subtopic }}</small>@endif @if($i->objectives)<em>{{ Str::limit(str_replace("\n", ' · ', $i->objectives), 160) }}</em>@endif
@foreach($d['notes'] as $n)<span class="sw-note"><x-icon name="circle-check"/>{{ $n->file_id ? 'Lesson plan (PDF)' : Str::limit(trim(strip_tags((string) $n->body)), 70) }}</span>@endforeach</span>
<span class="sw-act">@if(! $d['root'])<small class="muted">Waiting for the SUBEB lesson</small>@else<x-modal-button :label="$d['notes']->isEmpty() ? '+ Add note' : '+ Another note'" :variant="$d['notes']->isEmpty() ? 'primary' : 'secondary'" :title="'Note for '.$days[$i->day].': '.$i->topic"><form method="post" action="/teach/{{ $class->id }}/{{ $i->id }}" enctype="multipart/form-data">@csrf<input type="hidden" name="action" value="supplement">
<p class="muted">Your learners in {{ $class->name }} see it under "My teacher", on {{ $days[$i->day] }} of week {{ $week }}.</p>
<label>Note for your learners<textarea name="body" rows="6" maxlength="10000" placeholder="What we learnt today, examples, homework…"></textarea></label>
<label>Or a lesson plan or worksheet (PDF)<input type="file" name="file" accept="application/pdf"></label>
<label>Why your class needs this<input name="reason" required minlength="5" maxlength="240" placeholder="e.g. Summary of the lesson for my class"></label>
<div class="page-actions"><button class="btn btn-primary"><x-icon name="plus"/>Add for my class</button></div></form></x-modal-button>@endif</span></li>@endforeach</ol>
</section>@endforeach
@endif
@endsection
