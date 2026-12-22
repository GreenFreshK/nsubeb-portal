@extends('layout')
@section('title', $system->title)
@section('body')
@include('standards.nav', ['title' => $system->title])
@php $here = '/standards/grading?system='.$system->code; @endphp
<div class="subject-hero"><div><h3>{{ $system->title }}</h3><span class="muted">For {{ $system->education->join(', ') ?: 'no education level yet' }} · Pass mark {{ $system->body['pass_mark'] }}% · Last changed {{ \Illuminate\Support\Carbon::parse($system->work->updated_at)->format('j M Y') }}@if($system->work->officer_name) by {{ $system->work->officer_name }}@endif</span></div>
<div class="row-actions"><x-button size="sm" variant="secondary" icon="arrow-left" href="/standards/grading">All grading systems</x-button> <x-modal-button label="Edit" title="Edit {{ $system->title }}">@include('standards._system', ['s' => $system])</x-modal-button></div></div>
@if($system->problems)<x-alert type="warning">{{ $system->live ? 'These changes are not in use yet. The previous grades still apply.' : 'This grading system is not in use yet.' }} {{ implode(' ', $system->problems) }}</x-alert>@endif

<form method="post" id="grades-delete" class="gs-selected" data-check-bar="grades" hidden>@csrf<input type="hidden" name="action" value="grades-delete"><input type="hidden" name="system" value="{{ $system->code }}"><input type="hidden" name="base" value="{{ $system->work->id }}"><input type="hidden" name="back" value="{{ $here }}">
<span><x-icon name="circle-check"/> <strong data-check-count="grades">0</strong> selected</span><x-button variant="danger" icon="trash-2" data-confirm="Delete the selected grades?">Delete selected</x-button></form>

<x-card title="Grade marks">
<x-slot:actions><x-button variant="success" icon="layers" href="{{ $here }}&add=many">Add multiple grades</x-button>
<x-modal-button variant="primary" size="" label="Add single grade"><form method="post">@csrf<input type="hidden" name="action" value="grades"><input type="hidden" name="system" value="{{ $system->code }}"><input type="hidden" name="base" value="{{ $system->work->id }}"><input type="hidden" name="back" value="{{ $here }}">
<div class="grid">@include('standards._grade', ['g' => null, 'many' => true])</div><button>Save grade</button></form></x-modal-button></x-slot:actions>
@if(! $system->grades)<x-empty icon="layers" title="No grades yet">Use Add multiple grades to enter them all at once.</x-empty>@else
<label class="gs-search"><span class="sr-only">Search grades</span><x-icon name="search"/><input type="search" placeholder="Search grades..." data-table-search="grades-table" autocomplete="off"></label>
<div class="table-wrap"><table id="grades-table" class="gs-table"><thead><tr><th><input type="checkbox" data-check-all="grades" aria-label="Select all grades"></th><th>#</th><th>Grade name</th><th>Start marks</th><th>End marks</th><th>Remark</th><th class="n">Actions</th></tr></thead><tbody>
@foreach($system->grades as $g)<tr><td><input type="checkbox" name="keys[]" value="{{ $g['key'] }}" form="grades-delete" data-check-group="grades" aria-label="Select {{ $g['grade'] }}"></td><td class="gs-no">#{{ sprintf('%02d', $loop->iteration) }}</td><td><strong>{{ $g['grade'] }}</strong></td>
<td><span class="pill pill-planned">{{ number_format($g['min'], 2) }}%</span></td><td><span class="pill pill-open">{{ number_format($g['max'], 2) }}%</span></td><td>{{ $g['remark'] ?: '-' }}</td>
<td class="n"><div class="row-actions"><x-modal-button label="Edit" title="Edit grade {{ $g['grade'] }}"><form method="post">@csrf<input type="hidden" name="action" value="grade"><input type="hidden" name="system" value="{{ $system->code }}"><input type="hidden" name="base" value="{{ $system->work->id }}"><input type="hidden" name="back" value="{{ $here }}"><input type="hidden" name="key" value="{{ $g['key'] }}">
<div class="grid">@include('standards._grade', ['g' => $g, 'many' => false])</div><button>Save grade</button></form></x-modal-button>
<form method="post" class="inline">@csrf<input type="hidden" name="action" value="grades-delete"><input type="hidden" name="system" value="{{ $system->code }}"><input type="hidden" name="base" value="{{ $system->work->id }}"><input type="hidden" name="back" value="{{ $here }}"><input type="hidden" name="keys[]" value="{{ $g['key'] }}"><x-button size="sm" variant="danger" data-confirm="Delete grade {{ $g['grade'] }}?">Delete</x-button></form></div></td></tr>@endforeach
</tbody></table></div>
<p class="muted">A mark between two grades, such as 69.5 when one grade ends at 69 and the next starts at 70, takes the lower grade.</p>
@endif
</x-card>
@endsection
