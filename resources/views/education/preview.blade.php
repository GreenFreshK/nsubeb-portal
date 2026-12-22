@extends('layout')
@section('title','Import review')
@section('body')
@include('education.nav')
<h1>Review {{ $kind }} import</h1>
<section class="card"><p>{{ count($rows) }} rows / {{ count($issues) }} errors. No records saved yet.</p>
@if($issues)<a href="/sheets/{{ $kind }}/{{ $id }}">Download errors</a>
@foreach($issues as [$line,$message])<p>Row {{ $line }} / {{ $message }}</p>@endforeach
@else<form method="post" action="/sheets/{{ $kind }}/{{ $id }}">@csrf<button>Confirm import</button></form>@endif
<h2>First ten rows</h2>@foreach(array_slice($rows,0,10) as $row)<p>{{ implode(' / ',array_slice(array_filter($row,'is_scalar'),0,2)) }}</p>@endforeach</section>
@endsection
