@extends('layout')
@section('title', $title)
@section('body')
<form method="post" action="/class-subjects">@csrf<input type="hidden" name="action" value="teachers"><input type="hidden" name="class_id" value="{{ $c->id }}">
<x-card :title="'Teachers for '.$c->name">
<x-slot:actions><x-button size="sm" variant="secondary" href="/class-subjects/level/{{ $c->level }}?school={{ $c->unit_id }}">Cancel</x-button></x-slot:actions>
<div class="subject-hero"><div><h3>{{ $c->level_name }} · Session {{ $c->session_name }}</h3><span class="muted">{{ $c->name }} inherits the subjects of {{ $c->level_name }}. Choose the teacher for each, or "No teacher yet". Changing a teacher keeps the previous assignment in the history.</span></div></div>
@if($rows->isEmpty())<x-empty icon="book-open" title="No subjects yet">Add subjects to {{ $c->level_name }} first; this arm then inherits them.</x-empty>
@else
@if($teachers->isEmpty())<x-alert type="warning">No staff are posted at this school yet. Choose "No teacher yet" and come back once staff are posted.</x-alert>@endif
<div class="assign-rows">
@foreach($rows as $s)
<div class="assign-row teacher-row"><span class="row-number">{{ $loop->iteration }}</span>
<div><span class="muted">{{ $s->category ?? 'Subject' }}</span><strong class="teacher-subject">{{ $s->name }}</strong><input type="hidden" name="subject[]" value="{{ $s->subject }}"></div>
<label>Teacher<select name="teacher[]" required data-searchable><option value="">Choose a teacher</option><option value="later" @selected(! $s->teacher_id)>No teacher yet (add later)</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected($s->teacher_id == $t->id)>{{ $t->surname }}, {{ $t->first_name }}</option>@endforeach</select></label>
</div>
@endforeach
</div>
<div class="assign-foot"><span class="muted">{{ $rows->count() }} subject(s)</span><x-button icon="check">Save teachers</x-button></div>
@endif
</x-card>
</form>
@endsection
