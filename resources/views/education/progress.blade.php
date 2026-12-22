@extends('layout')
@section('title','Import progress')
@section('body')
@include('education.nav')
<h1>{{ ucfirst($b->kind) }} import</h1>
<section class="card"><h2>{{ ucfirst($b->state) }}</h2>
<progress max="{{ $b->count }}" value="{{ $b->progress }}"></progress>
<p>{{ $b->progress }} committed of {{ $b->count }} / {{ $b->failures }} errors</p>
<p>{{ $b->message }}</p><a href="/imports/{{ $b->id }}">Refresh progress</a>
@if($b->state==='preview')<a href="/sheets/{{ $b->kind }}/{{ $b->id }}?review=1">Review validation</a>@endif
@if(in_array($b->state,['invalid','failed','queued','validating']))<form method="post">@csrf
@if(in_array($b->state,['failed','invalid']))<button name="action" value="retry">Retry from last commit</button>@endif
<button name="action" value="cancel">Cancel remaining rows</button></form>@endif
</section>@endsection
