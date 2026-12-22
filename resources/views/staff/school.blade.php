@extends('layout')
@section('title', $title)
@section('body')
<x-page-header :title="$title" :subtitle="$subtitle"/>
<x-card class="ba-start">
<form method="get" action="{{ $action }}">
<div class="ba-title"><span class="ba-badge"><x-icon :name="($office ?? false) ? 'building-2' : 'school'"/></span><h2>Which {{ ($office ?? false) ? 'office' : 'school' }}?</h2></div>
<div class="grid">
@if($schools->pluck('lgea_id')->unique()->count() > 1)<label>LGEA<select id="ba-lgea"><option value="">All LGEAs</option>@foreach($schools->unique('lgea_id') as $s)<option value="{{ $s->lgea_id }}">{{ $s->lgea }}</option>@endforeach</select></label>@endif
<label>{{ ($office ?? false) ? 'Office' : 'School' }}<select name="school" required data-filter-by="ba-lgea"><option value="">Choose {{ ($office ?? false) ? 'the office' : 'a school' }}</option>@foreach($schools as $s)<option value="{{ $s->id }}" data-parent="{{ $s->lgea_id }}">{{ $s->name }}</option>@endforeach</select></label>
</div>
<x-button icon="arrow-right">Continue</x-button>
</form>
</x-card>
@endsection
