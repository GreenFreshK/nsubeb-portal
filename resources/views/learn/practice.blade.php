@extends('layout')
@section('title', 'Practice')
@section('body')
<x-page-header title="Practice" subtitle="Try as often as you like. You see the answers at the end, and it never goes into your results."/>
@include('learn._tabs')
<p class="of-hint"><x-icon name="download"/><a href="/offline">Practise without internet</a></p>
@if($tests->isEmpty())<x-card><x-empty icon="target" title="No practice yet">Practice for your class will show here.</x-empty></x-card>@endif
@foreach($tests->groupBy('subject_name') as $subject => $list)<h2 class="lh-h">{{ $subject }}</h2><div class="lh-tests">@foreach($list as $t)@php $x = $record[$t->id] ?? null; $why = $used($t, $x['used'] ?? 0); $n = $t->draw ?: count(json_decode($t->questions, true) ?: []); @endphp<section class="card lh-test"><h3>{{ $t->title }}</h3><p class="muted">{{ $t->term_name }}{{ $t->week ? ', week '.$t->week : '' }} · {{ $n }} questions{{ $t->minutes ? " · $t->minutes minutes" : '' }}</p>
@if(($x['best'] ?? null) !== null)<p class="lh-best"><x-icon name="star"/>Best score <b>{{ $x['best'] }}%</b><small class="muted">{{ $x['used'] }} {{ Str::plural('try', $x['used']) }}</small></p>@endif
@if(($x['open'] ?? null) || ! $why)<form method="post" action="/learn/test/{{ $t->id }}/start">@csrf<button><x-icon name="play"/>{{ ($x['open'] ?? null) ? 'Continue' : ($x ? 'Try again' : 'Start') }}</button>@if($x['last'] ?? null)<x-button href="/learn/attempt/{{ $x['last'] }}/result" variant="secondary">Last answers</x-button>@endif</form>@else<p class="muted">{{ $why }}</p>@endif</section>@endforeach</div>@endforeach
@endsection
