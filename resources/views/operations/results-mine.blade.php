@extends('layout')
@section('title','My results')
@section('body')
<h1>My results</h1>
@forelse($sheets as $s)<p class="card row"><span>{{ $s->session_name }} / {{ $s->term_name }} / {{ $s->class_name }}</span><span><a href="/results/card?sheet={{ $s->id }}&person={{ $me->id }}&format=html">View</a> / <a href="/results/card?sheet={{ $s->id }}&person={{ $me->id }}" target="_blank">PDF</a></span></p>@empty<p class="card">No released results yet.</p>@endforelse
<p><a href="/cbt">Computer-based tests</a> / <a href="/elearning">E-learning</a> / <a href="/elibrary">E-library</a></p>
@endsection
