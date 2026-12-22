@extends('layout')
@section('title', 'Schools management')
@section('body')
<section class="stats" aria-label="School figures">
  <x-stat label="Total schools" :value="$stats['total']" icon="school" color="blue"/>
  <x-stat label="Active schools" :value="$stats['active']" icon="circle-check" color="green"/>
  <x-stat label="Inactive or closed" :value="$stats['inactive']" icon="circle-x" color="red"/>
  <x-stat label="Total learners" :value="$stats['learners']" icon="graduation-cap" color="orange" sub="With an open enrolment"/>
</section>
<x-card>
  <div class="card-header"><div><h2><span class="card-title-icon"><x-icon name="school"/></span>Schools directory</h2></div>
    @if($canExport)<x-export-buttons :query="$query"/>@endif</div>
  <form method="get" class="filter-row" role="search">
    <label>Status<select name="status"><option value="">All statuses</option><option value="active" @selected(($query['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($query['status'] ?? '') === 'inactive')>Inactive or closed</option></select></label>
    @if($lgeas->count() > 1)<label>LGEA<select name="lgea"><option value="">All LGEAs</option>@foreach($lgeas as $l)<option value="{{ $l->id }}" @selected((int) ($query['lgea'] ?? 0) === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></label>@endif
    <label>Search<span class="input-group"><input name="q" value="{{ $query['q'] ?? '' }}" placeholder="Search schools by name or code" maxlength="120"><button aria-label="Search"><x-icon name="search"/></button></span></label>
  </form>
  @include('directories.table-schools', ['rows' => $rows, 'entries' => $entries])
</x-card>
@endsection
