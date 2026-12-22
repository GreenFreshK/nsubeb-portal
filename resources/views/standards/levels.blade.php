@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
<x-card title="Education levels">
<x-slot:actions><x-modal-button variant="primary" size="" label="Add education level" title="Add an education level"><form method="post">@csrf<input type="hidden" name="action" value="education"><div class="grid">
<label>Name<input name="name" required maxlength="120" placeholder="Senior Secondary"></label></div><p class="muted">The code, short name and order are created for you.</p><button>Add education level</button></form></x-modal-button></x-slot:actions>
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Name</th><th>Short name</th><th>Class levels</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($educations as $e)<tr><td class="muted">{{ $e->position }}</td><td><strong>{{ $e->name }}</strong></td><td><span class="pill">{{ $e->short_name }}</span></td><td>{{ $levels->where('parent_id', $e->id)->count() }}</td><td><x-status :active="(bool) $e->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $e->name }}"><form method="post">@csrf<input type="hidden" name="action" value="education"><input type="hidden" name="id" value="{{ $e->id }}"><div class="grid">
<label>Name<input name="name" value="{{ $e->name }}" required></label><label>Short name<input name="short_name" value="{{ $e->short_name }}" maxlength="40"></label>
<label>Order<input type="number" name="position" value="{{ $e->position }}" min="0"></label><label>Active<select name="active"><option value="1" @selected($e->active)>Yes</option><option value="0" @selected(! $e->active)>No</option></select></label></div><button>Save</button></form></x-modal-button>
@include('standards._delete', ['id' => $e->id, 'label' => $e->name])</div></td></tr>@endforeach
</tbody></table></div>
</x-card>

<x-card title="Class levels">
<x-slot:actions><x-modal-button variant="primary" size="" label="Add class level" title="Add a class level">@include('standards._level', ['l' => null])</x-modal-button></x-slot:actions>
<p class="muted">Order sets how classes are listed. Progression is the class learners move to at the end of a session.</p>
@foreach($educations as $e)
<h3>{{ $e->name }}</h3>
@php $rows = $levels->where('parent_id', $e->id); @endphp
@if($rows->isEmpty())<x-empty icon="layers" title="No class levels for {{ $e->name }}"/>@else
<div class="table-wrap"><table><thead><tr><th>Order</th><th>Name</th><th>Short name</th><th>Progresses to</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($rows as $l)<tr><td class="muted">{{ $l->position }}</td><td><strong>{{ $l->name }}</strong></td><td><span class="pill">{{ $l->short_name }}</span></td><td>{{ $levels->firstWhere('id', $progressions[$l->id] ?? 0)?->name ?? '-' }}</td><td><x-status :active="(bool) $l->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $l->name }}">@include('standards._level', ['l' => $l])</x-modal-button> @include('standards._delete', ['id' => $l->id, 'label' => $l->name])</div></td></tr>@endforeach
</tbody></table></div>@endif
@endforeach
</x-card>
@endsection
