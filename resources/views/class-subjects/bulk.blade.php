@extends('layout')
@section('title', $title)
@section('body')
@php $office = $mode === 'office'; @endphp
<form method="post" action="/class-subjects" id="bulk-assign">@csrf<input type="hidden" name="action" value="bulk">
@unless($office)<input type="hidden" name="school" value="{{ $school->id }}">@endunless

<x-card title="Step 1: Choose the classes">
<x-slot:actions><x-button size="sm" variant="secondary" href="/class-subjects{{ $office ? '' : '?school='.$school->id }}">Cancel</x-button></x-slot:actions>
<div class="subject-hero"><div><h3>{{ $office ? 'Schools in your area' : $school->name }}</h3>
<span class="muted">{{ $office ? 'Tick the classes. The subjects are added to those classes in the chosen schools, and every arm (for example Primary 1A and 1B) inherits them in every session. Only missing subjects are added; what a school deactivated stays deactivated. Schools add the teachers.' : 'Tick the classes the subjects apply to. Every arm of a ticked class (for example Primary 1A and 1B) inherits them in every session, so this is done once.'.($session ? ' The teacher you choose is set in each arm this session ('.$session->name.'); change it per arm later.' : '') }}</span></div></div>
@if($office)
<div class="grid">
@if($offices->pluck('lgea_id')->unique()->count() > 1)<label>LGEA<select name="lgea" id="bulk-lgea"><option value="">All LGEAs in your area</option>@foreach($offices->unique('lgea_id') as $o)<option value="{{ $o->lgea_id }}">{{ $o->lgea }}</option>@endforeach</select></label>@endif
<label>School<select name="target" data-filter-by="bulk-lgea"><option value="">All schools{{ $offices->pluck('lgea_id')->unique()->count() > 1 ? ' in the chosen LGEA, or in every LGEA' : '' }}</option>@foreach($offices->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea }}">@foreach($list as $o)<option value="{{ $o->id }}" data-parent="{{ $o->lgea_id }}">{{ $o->name }}</option>@endforeach</optgroup>@endforeach</select></label>
</div>
@endif
@foreach($levels->groupBy('education_name') as $edu => $list)
<fieldset class="class-picks"><legend>{{ $edu }}</legend><label class="check pick-all"><input type="checkbox" data-check-all="lv-{{ $loop->index }}"> All</label>
@foreach($list as $l)<label class="check"><input type="checkbox" name="levels[]" value="{{ $l->id }}" data-check-group="lv-{{ $loop->parent->index }}" @checked(in_array((int) $l->id, old('levels', $picked)))> {{ $l->name }}</label>@endforeach</fieldset>
@endforeach
@if($levels->isEmpty())<x-empty icon="presentation" title="No classes">The school type offers no class levels yet.</x-empty>@endif
</x-card>

<x-card title="Step 2: Choose the subjects{{ $office ? '' : ' and teachers' }}">
<div class="tip-box"><x-icon name="sparkles"/><p><strong>Tip:</strong> use the green <span class="pill pill-open"><x-icon name="plus"/> Add</span> button on any row to add another subject below it.{{ $office ? '' : ' If a subject has no teacher yet, choose "No teacher yet" and add the teacher later from the class page (Set teachers).' }}</p></div>
@if(! $office && $teachers->isEmpty())<x-alert type="warning">No staff are posted at this school yet. Choose "No teacher yet" in each row and add teachers once staff are posted.</x-alert>@endif
<div class="assign-rows" id="subject-rows" data-rows="row-template">
@include('class-subjects._row', ['s' => null, 'withTeacher' => ! $office, 'teachers' => $teachers ?? collect()])
</div>
<div class="assign-foot"><span class="muted"><strong data-row-count="subject-rows">1</strong> subject(s) in this form</span>
<x-button icon="check">Assign subjects</x-button></div>
</x-card>
</form>
<template id="row-template">@include('class-subjects._row', ['s' => null, 'withTeacher' => ! $office, 'teachers' => $teachers ?? collect()])</template>
@endsection
