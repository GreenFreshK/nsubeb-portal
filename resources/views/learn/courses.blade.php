@extends('layout')
@section('title', 'My courses')
@section('body')
<x-page-header title="My courses"><x-button href="/learn/lessons?saved=1" variant="secondary" icon="bookmark">My bookmarks</x-button></x-page-header>
@include('learn._tabs')
@if(! $courses)<x-card><x-empty icon="book-open" title="No courses yet">The lessons and videos of your class will show here, week by week.</x-empty></x-card>@endif
<div class="cs-cards">@foreach($courses as $c)@php $url = '/learn/course/'.$c->subject->id.'/'.$c->term.($c->next ? '?item='.$c->next->kind.'-'.$c->next->root_id : ''); $pct = $c->total ? intdiv($c->done * 100, $c->total) : 0; @endphp
<a class="cs-card" href="{{ $url }}"><span class="cs-cover"><x-icon name="monitor-play" size="lg"/><small>{{ App\AcademicCalendar::TERM_NAMES[$c->term] }}</small></span>
<span class="cs-card-body"><strong>{{ $c->subject->name }}</strong><small>{{ $c->weeks }} {{ Str::plural('week', $c->weeks) }} · {{ $c->videos }} {{ Str::plural('video', $c->videos) }} · {{ $c->lessons }} {{ Str::plural('lesson', $c->lessons) }}</small>
<progress max="100" value="{{ $pct }}" aria-label="{{ $c->subject->name }}: {{ $pct }}% done"></progress><small>{{ $pct }}% done</small>
@if($c->next)<span class="cs-next">{{ $c->started ? 'Continue' : 'Start' }}: week {{ $c->next->week }}, {{ $c->next->title }}</span>@else<span class="cs-next">Finished. Watch again</span>@endif</span></a>@endforeach</div>
@endsection
