@extends('layout')
@section('title', 'Wards')
@section('body')
@php $was = old('action'); @endphp
<x-page-header title="Political wards" :subtitle="$lgea ? $lgea->name : 'Each local government groups its schools by political ward.'">
@if($lgea)<x-button href="/enrolment/charts?lgea={{ $lgea->id }}" variant="secondary" icon="chart-column">Charts by ward</x-button>@endif
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($lgeas->count() > 1)<x-card><form method="get" class="ll-filter"><label>Local government<select name="lgea" data-searchable data-autosubmit><option value="">Choose one</option>@foreach($lgeas as $l)<option value="{{ $l->id }}" @selected($lgea?->id === $l->id)>{{ $l->name }}</option>@endforeach</select></label><button class="btn btn-secondary">Show</button></form></x-card>@endif
@if(! $lgea)<x-card><x-empty icon="map" title="Choose a local government">Pick one above to see its wards.</x-empty></x-card>@else

@if($zones->isNotEmpty() && $schools->isNotEmpty())@php $names = $zones->pluck('name', 'id'); $suggested = $schools->filter(fn ($s) => $s->suggested && $s->zone_id)->count(); $none = $schools->whereNull('zone_id')->count(); @endphp
<form method="post" action="/wards">@csrf<input type="hidden" name="lgea" value="{{ $lgea->id }}">
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="school"/></span><div><h2>Which ward is each school in?</h2><p class="muted">{{ $none }} of {{ $schools->count() }} without a ward.@if($suggested) {{ $suggested }} {{ Str::plural('ward', $suggested) }} suggested from the INEC polling units: check them.@endif Tick schools, then choose their ward below.</p></div></div>
<div class="zn-tools"><label>Show<select data-row-filter="zn-table" data-plain><option value="">All schools</option><option value="none" @selected($none && ! $suggested)>Without a ward ({{ $none }})</option>@if($suggested)<option value="suggested" selected>Suggested, to check ({{ $suggested }})</option>@endif @foreach($zones as $z)<option value="w{{ $z->id }}">{{ $z->name }} ({{ $schools->where('zone_id', $z->id)->count() }})</option>@endforeach</select></label>
<label class="input-prefix pm-search"><span><x-icon name="search"/></span><input type="search" data-table-search="zn-table" placeholder="Find a school" aria-label="Find a school"></label></div>
<div class="en-table"><table id="zn-table"><thead><tr><th><input type="checkbox" data-check-all="schools" aria-label="Select all shown"></th><th class="num">S/N</th><th>School</th><th>Ward</th></tr></thead><tbody>@foreach($schools as $s)<tr data-filter="{{ $s->zone_id ? 'w'.$s->zone_id : 'none' }}{{ $s->suggested && $s->zone_id ? ' suggested' : '' }}"><td><input type="checkbox" name="schools[]" value="{{ $s->id }}" data-check-group="schools" aria-label="{{ $s->name }}"></td><td class="num">{{ $loop->iteration }}</td><td><strong>{{ $s->name }}</strong></td>
<td>@if($s->zone_id){{ $names[$s->zone_id] ?? '' }}@if($s->suggested) <span class="pill pill-planned" title="{{ $s->suggested }}">Suggested</span>@endif @else<span class="muted">No ward</span>@endif</td></tr>@endforeach</tbody></table></div></section>
<div class="pm-bar" data-check-bar="schools" hidden><strong><span data-check-count="schools">0</span> selected</strong>
<label class="zn-to">Put them in<select name="zone" data-plain required><option value="" disabled selected>Choose a ward</option>@foreach($zones as $z)<option value="{{ $z->id }}">{{ $z->name }}</option>@endforeach<option value="none">No ward</option></select></label>
<button class="btn btn-success" name="action" value="group"><x-icon name="check"/>Save ward</button>@if($suggested)<button class="btn btn-secondary" name="action" value="confirm" formnovalidate><x-icon name="check-check"/>Suggested ward is right</button>@endif</div></form>@endif
<details class="card zn-names" @if($zones->isEmpty() || $schools->isEmpty() || in_array($was, ['add', 'rename'], true)) open @endif><summary><span class="ba-badge"><x-icon name="map"/></span><span><strong>Ward names of {{ $lgea->name }} ({{ $zones->count() }})</strong><small class="muted">Add, rename or delete a ward.</small></span></summary>
@if($zones->isNotEmpty())<ul class="zn-list">@foreach($zones as $z)<li><form method="post" action="/wards">@csrf<input type="hidden" name="lgea" value="{{ $lgea->id }}"><input type="hidden" name="id" value="{{ $z->id }}">
<input name="name" maxlength="60" value="{{ $was === 'rename' && (int) old('id') === (int) $z->id ? old('name') : $z->name }}" aria-label="Name of the ward"><span class="pill">{{ $n = $schools->where('zone_id', $z->id)->count() }} {{ Str::plural('school', $n) }}</span>
<button class="btn btn-secondary btn-sm" name="action" value="rename"><x-icon name="check"/>Save name</button><button class="btn btn-danger-outline btn-sm" name="action" value="delete" data-confirm="Delete {{ $z->name }}? Its schools stay, without a ward."><x-icon name="trash-2"/>Delete</button></form></li>@endforeach</ul>@endif
<form method="post" action="/wards" class="ll-filter">@csrf<input type="hidden" name="lgea" value="{{ $lgea->id }}"><input type="hidden" name="action" value="add"><label>New wards <small class="muted">(separate them with commas)</small><input name="names" maxlength="1000" value="{{ $was === 'add' ? old('names') : '' }}" placeholder="e.g. Gayam, Chiroma"></label><button class="btn"><x-icon name="plus"/>Add</button></form></details>
@endif
@endsection
