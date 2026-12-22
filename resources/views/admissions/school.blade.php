@extends('layout')
@section('title', 'Bulk learner admission')
@section('body')
<x-page-header title="Bulk learner admission" subtitle="Admit a whole class at once. Start by choosing the school."/>
<x-card class="ba-start">
<form method="get" action="/learners/bulk">
<div class="ba-title"><span class="ba-badge"><x-icon name="school"/></span><h2>Which school?</h2></div>
<div class="grid">
@if($schools->pluck('lgea_id')->unique()->count() > 1)<label>LGEA<select id="ba-lgea"><option value="">All LGEAs</option>@foreach($schools->unique('lgea_id') as $s)<option value="{{ $s->lgea_id }}">{{ $s->lgea }}</option>@endforeach</select></label>@endif
<label>School<select name="school" required data-filter-by="ba-lgea"><option value="">Choose a school</option>@foreach($schools as $s)<option value="{{ $s->id }}" data-parent="{{ $s->lgea_id }}">{{ $s->name }}</option>@endforeach</select></label>
</div>
<x-button icon="arrow-right">Continue</x-button>
</form>
</x-card>
@endsection
