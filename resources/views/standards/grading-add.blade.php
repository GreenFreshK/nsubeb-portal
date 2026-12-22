@extends('layout')
@section('title', 'Add multiple grades')
@section('body')
@include('standards.nav', ['title' => 'Add multiple grades'])
@php $here = '/standards/grading?system='.$system->code; $rows = old('name') ? collect(old('name'))->map(fn ($v, $i) => ['grade' => $v, 'min' => old("min.$i"), 'max' => old("max.$i"), 'remark' => old("remark.$i")])->values() : collect([null]); @endphp
<form method="post" action="/standards/grading">@csrf<input type="hidden" name="action" value="grades"><input type="hidden" name="system" value="{{ $system->code }}"><input type="hidden" name="base" value="{{ $system->work->id }}"><input type="hidden" name="back" value="{{ $here }}">
<x-card title="{{ $system->title }}">
@if($system->grades)<p class="muted">Already added: @foreach($system->grades as $g)<span class="pill">{{ $g['grade'] }} {{ $g['min'] }} – {{ $g['max'] }}</span> @endforeach</p>@endif
<div class="assign-rows" id="grade-rows" data-rows="grade-template">
@foreach($rows as $g)@include('standards._grade-row', ['g' => $g])@endforeach
</div>
<p class="gs-add"><x-button type="button" variant="success" icon="plus" data-row-add="grade-rows">Add another grade</x-button></p>
<div class="assign-foot"><x-button variant="secondary" icon="arrow-left" href="{{ $here }}">Cancel</x-button><x-button icon="check">Save all grades</x-button></div>
</x-card></form>
<template id="grade-template">@include('standards._grade-row', ['g' => null])</template>
@endsection
