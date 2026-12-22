@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
<x-card title="Assign curriculum subjects to school classes">
<x-slot:actions><x-button size="sm" variant="secondary" href="/class-subjects">View school class subjects</x-button><x-button icon="plus" variant="success" href="/class-subjects/bulk">Auto-assign subjects</x-button></x-slot:actions>
<p class="muted">Public schools follow the same curriculum, so HQ and LGEA offices can give many classes their subjects in one step: choose the subjects, then tick the class levels they apply to. No teachers are needed; each school adds its teachers, optional subjects and choice-group subjects on its Class subjects page.</p>
@if($assigned)<div class="stats"><x-stat label="Classes this session" :value="(int) $assigned->classes" icon="presentation" color="blue"/><x-stat label="With subjects" :value="(int) $assigned->with_subjects" icon="book-open" color="green"/><x-stat label="Without subjects" :value="(int) $assigned->classes - (int) $assigned->with_subjects" icon="triangle-alert" color="orange"/></div>@endif
</x-card>
@endsection
