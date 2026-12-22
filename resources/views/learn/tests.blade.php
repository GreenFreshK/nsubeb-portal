@extends('layout')
@section('title', 'My tests')
@section('body')
<x-page-header title="My tests" subtitle="These tests count for your results."/>
@include('learn._tabs')
@if(! array_filter($groups))<x-card><x-empty icon="clipboard-list" title="No tests yet">Tests from your teachers and from SUBEB will show here.</x-empty></x-card>@endif
@foreach(['open' => 'Open now', 'soon' => 'Coming', 'done' => 'Finished', 'missed' => 'Not taken'] as $key => $head)@if($groups[$key])<h2 class="lh-h">{{ $head }}</h2><div class="lh-tests">@foreach($groups[$key] as $t)@php $x = $record[$t->id] ?? null; $left = max(1, $t->attempts) - ($x['used'] ?? 0); @endphp<section class="card lh-test"><h3>{{ $t->title }}</h3><p class="muted">{{ $t->subject_name }} · {{ App\Cbt::MODES[$t->mode] }}{{ $t->minutes ? ", $t->minutes minutes" : '' }}</p><p>{{ $key === 'soon' ? 'Opens '.date('j M Y, H:i', strtotime($t->opens_at)) : (($key === 'open' ? 'Closes ' : 'Closed ').date('j M Y, H:i', strtotime($t->closes_at))) }}</p>
@if($key === 'open')<form method="post" action="/learn/test/{{ $t->id }}/start" data-kind="assessed">@csrf<button @if(! ($x['open'] ?? null) && $t->minutes) data-confirm="The clock starts now: {{ $t->minutes }} minutes. Are you ready?" @endif><x-icon name="play"/>{{ ($x['open'] ?? null) ? 'Continue' : 'Start' }}</button><small class="muted">{{ $left > 0 ? $left.' '.Str::plural('attempt', $left).' left' : '' }}</small></form>@endif
@if($x['last'] ?? null)@if(App\Attempts::shows($t))<p class="lh-best"><x-icon name="star"/>Best score <b>{{ $x['best'] }}%</b></p>@endif<a href="/learn/attempt/{{ $x['last'] }}/result">{{ App\Attempts::shows($t) ? 'See my result' : 'Waiting for the score' }}</a>@endif</section>@endforeach</div>@endif @endforeach
@endsection
