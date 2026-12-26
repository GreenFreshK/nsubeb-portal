@extends('layout')
@section('title', 'My learning')
@section('body')
@php $hour = (int) now()->setTimezone('Africa/Lagos')->format('G'); @endphp
<header class="lh-hero"><div><p class="lh-over">{{ now()->setTimezone('Africa/Lagos')->format('l, j F Y') }}</p><h1>Good {{ $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening') }}, {{ $mine->person->first_name }}</h1><p>{{ $mine->class->name }}{{ $term ? ' · '.$term->name : '' }}{{ $at['school'] ? ' · week '.$at['week'] : '' }}</p></div>
<a href="/learn/progress" class="lh-flame"><x-icon name="flame"/><strong>{{ $streak['current'] }}</strong><span>{{ Str::plural('day', $streak['current']) }} in a row</span><small>{{ $streak['today'] ? 'Done for today' : 'Learn something today' }}</small></a></header>
@include('learn._tabs')
@foreach($open as $a)<x-alert type="warning">You have not finished "{{ $a->title }}". <a href="/learn/attempt/{{ $a->id }}">Continue</a></x-alert>@endforeach
@if($tests->isNotEmpty())<section class="card"><h2>Tests</h2><ul class="lh-list">@foreach($tests as $t)@php $soon = now()->lessThan($t->opens_at); @endphp<li><span class="lh-dot"><x-icon name="clipboard-list"/></span><span><strong>{{ $t->title }}</strong><small>{{ $t->subject_name }} · {{ $soon ? 'opens '.date('j M, H:i', strtotime($t->opens_at)) : 'closes '.date('j M, H:i', strtotime($t->closes_at)) }}</small></span>@if(! $soon)<x-button href="/cbt" size="sm">Open</x-button>@endif</li>@endforeach</ul></section>@endif
<h2 class="lh-h">My subjects</h2>
@include('learn._subjects')
@if($books->isNotEmpty())<div class="lb-head"><h2 class="lh-h">Books to read</h2><a href="/elibrary">Open the library</a></div>@include('library._shelf', ['books' => $books])@endif
@endsection
