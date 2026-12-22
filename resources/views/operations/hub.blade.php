@extends('layout')
@section('title','Operations')
@section('body')
@include('education.nav')
<h1>Operations</h1>
<div class="stats">
@foreach(App\Http\OperationsHub::modules() as $m)
<a class="card" href="{{ $m['url'] }}"><strong class="label">{{ $m['title'] }}</strong><span>{{ $m['text'] }}</span></a>
@endforeach
</div>
@endsection
