@extends('layout')
@section('title', 'Correct your shared note')
@section('body')
<x-page-header title="Correct your shared note" :subtitle="$n->subject_name.' · '.$n->level_name.', week '.$n->week"><x-button href="/shared-notes/{{ $n->id }}" variant="secondary" icon="arrow-left">Back</x-button></x-page-header>
@if($why)<x-alert type="warning"><div><strong>What to correct:</strong> {{ $why->comment }}</div></x-alert>@endif
<form class="card" method="post" action="/shared-notes/{{ $n->id }}">@csrf<input type="hidden" name="action" value="save"><p class="muted">You change only the shared copy. The lesson note your school approved stays as it is.</p>
@foreach(App\Lessons::FIELDS as $k => $label)<label>{{ $label }}@if($k === 'topic')<input name="topic" maxlength="300" required value="{{ old($k, $content[$k] ?? '') }}">@else<textarea name="{{ $k }}" rows="{{ $k === 'presentation' ? 10 : 3 }}" maxlength="5000">{{ old($k, $content[$k] ?? '') }}</textarea>@endif</label>@endforeach
<button><x-icon name="check"/>Save and send again</button></form>
@endsection
