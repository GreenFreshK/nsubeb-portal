@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
<x-card title="School types">
<p class="muted">Each school has exactly one type. A school sees only the class levels of the education levels mapped to its type.</p>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Education levels</th><th>Schools</th><th>Status</th><th>Edit</th></tr></thead><tbody>
@foreach($types->where('active', 1) as $t)<tr><td>{{ $t->name }}</td><td>{{ $educations->whereIn('id', $mapping[$t->id] ?? [])->pluck('name')->join(' + ') ?: 'Not mapped' }}</td><td>{{ $counts[$t->id] ?? 0 }}</td><td><x-status :active="(bool) $t->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $t->name }}">@include('standards._type', ['t' => $t])</x-modal-button> @include('standards._delete', ['id' => $t->id, 'label' => $t->name])</div></td></tr>@endforeach
</tbody></table></div>
<x-modal-button variant="primary" label="Add a school type">@include('standards._type', ['t' => null])</x-modal-button>
</x-card>
@endsection
