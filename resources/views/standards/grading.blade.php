@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
@php $missing = $educations->where('active', 1)->reject(fn ($e) => $systems->contains(fn ($s) => $s->live && $s->education->has($e->code))); @endphp
@if($missing->isNotEmpty())<x-alert type="warning">No grading system is in use for {{ $missing->pluck('name')->join(', ', ' and ') }} yet.</x-alert>@endif
<x-card title="Grading systems">
<x-slot:actions><x-modal-button variant="primary" size="" label="Add grading system">@include('standards._system', ['s' => null])</x-modal-button></x-slot:actions>
<p class="muted">Each education level has one grading system. Comment results use its grades too. A change is used as soon as you save it. Results that are already approved keep their grades.</p>
@if($systems->isEmpty())<x-empty icon="layers" title="No grading systems yet">Use Add grading system to create the first one.</x-empty>@endif
<div class="gs-list">
@foreach($systems as $s)
<section class="gs-card"><header><div><h3><a href="/standards/grading?system={{ $s->code }}">{{ $s->title }}</a></h3><span class="muted">{{ $s->education->join(', ') ?: 'No education level' }}</span></div>
<span class="pill pill-{{ $s->pending ? 'planned' : 'open' }}">{{ $s->live ? ($s->pending ? 'Changes not finished' : 'In use') : 'Not in use yet' }}</span></header>
<p class="gs-facts"><span>{{ count($s->grades) }} {{ count($s->grades) === 1 ? 'grade' : 'grades' }}</span><span>Pass mark {{ $s->body['pass_mark'] }}%</span></p>
<ul class="gs-grades">@foreach($s->grades as $g)<li><strong>{{ $g['grade'] }}</strong><span>{{ $g['min'] }} – {{ $g['max'] }}</span></li>@endforeach</ul>
<footer class="row-actions"><x-button size="sm" href="/standards/grading?system={{ $s->code }}">Manage grades</x-button>
<x-modal-button label="Edit" title="Edit {{ $s->title }}">@include('standards._system', ['s' => $s])</x-modal-button>
<form method="post" class="inline">@csrf<input type="hidden" name="action" value="system-delete"><input type="hidden" name="system" value="{{ $s->code }}"><x-button size="sm" variant="danger" data-confirm="Delete {{ $s->title }} and its grades? It is kept if class results already use it.">Delete</x-button></form></footer></section>
@endforeach
</div>
</x-card>
@endsection
