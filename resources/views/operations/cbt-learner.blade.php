@extends('layout')
@section('title','My tests')
@section('body')
<h1>My computer-based tests</h1>
@forelse($tests as $t)@php $mine = $attempts[$t->id] ?? collect(); $open = now()->between($t->opens_at, $t->closes_at); @endphp
<section class="card"><h2>{{ $t->title }}</h2><p>{{ $t->opens_at }} to {{ $t->closes_at }} / {{ $t->minutes }} minutes</p>
@foreach($mine->whereNotNull('submitted_at') as $a)<p>Attempt {{ $a->attempt }}: {{ $a->score }} of {{ $a->maximum }}</p>@endforeach
@if($open)<form method="post" action="/cbt/take/{{ $t->id }}">@csrf<button name="action" value="start">{{ $mine->whereNull('submitted_at')->isNotEmpty() ? 'Continue' : 'Start test' }}</button></form>@endif</section>
@empty<p class="card">No tests are available for your class.</p>@endforelse
@endsection
