@extends('layout')
@section('title', 'School courses')
@section('body')
<x-page-header title="School courses" subtitle="Extra courses your teachers made for your class."/>
@if($unplaced ?? false)<x-card><x-empty icon="users" title="You are not in a class yet">Courses show here when your school puts you in a class.</x-empty></x-card>
@elseif($courses->isEmpty())<x-card><x-empty icon="book-open" title="No school courses yet">Your lessons and practice are in <a href="/learn">My Learning</a>. Books are in the <a href="/elibrary">E-library</a>.</x-empty></x-card>
@else<div class="lh-cards">@foreach($courses as $n => $c)<a class="lh-card sc-card bh-{{ ['blue', 'purple', 'green', 'orange'][$n % 4] }}" href="/elearning/course/{{ $c->id }}"><h2>{{ $c->title }}</h2>@if($c->summary)<p class="lh-sub">{{ Str::limit($c->summary, 120) }}</p>@endif<progress max="100" value="{{ $c->progress }}" aria-label="Finished"></progress><small>{{ $c->progress }}% finished</small></a>@endforeach</div>@endif
@endsection
