@extends('layout')
@section('title',$test->title)
@section('body')
<h1>{{ $test->title }}</h1>
@if($attempt)<p class="notice">Submit before {{ $attempt->deadline }}. Answers sent after the time limit are not marked.</p>
<form method="post">@csrf<input type="hidden" name="action" value="submit">
@foreach($questions as $i=>$q)<fieldset class="card"><legend>Question {{ $loop->iteration }}</legend><p>{{ $q['body'] }}</p>@foreach($q['options'] as $o=>$text)<label><input type="radio" name="answer[{{ $i }}]" value="{{ $o }}"> {{ $text }}</label>@endforeach</fieldset>@endforeach
<button>Submit answers</button></form>
@else<form method="post">@csrf<button name="action" value="start">Start test</button></form>@endif
@endsection
