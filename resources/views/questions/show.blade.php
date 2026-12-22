@extends('layout')
@section('title', 'Question '.$q->id)
@section('body')
<x-page-header :title="'Question '.$q->id" :subtitle="$q->level_name.' · '.$q->subject_name.' · '.App\Questions::TYPES[$q->type]"><x-button href="/questions?scope={{ $q->scope }}&unit={{ $q->unit_id }}" variant="secondary" icon="arrow-left">Question bank</x-button>@if($edit)<x-button href="/questions/{{ $q->id }}/edit" icon="pencil">Change</x-button>@endif</x-page-header>
<section class="card">@include('questions._face', ['q' => $copy, 'alts' => App\Questions::alts([$copy])])
<p class="muted">{{ App\Questions::DIFFICULTY[$q->difficulty] }} · {{ App\Marks::num($q->marks) }} {{ Str::plural('mark', (float) $q->marks) }}{{ $q->topic ? ' · '.$q->topic : '' }} · by {{ $q->author_name }}</p>
@if($edit && $q->scope === 'school')<form method="post" action="/questions/{{ $q->id }}/state" class="page-actions">@csrf @if($q->state === 'draft')<button class="btn btn-success" name="state" value="published"><x-icon name="check"/>Ready for tests</button>@endif<button class="btn btn-secondary" name="state" value="archived" data-confirm="Take this question out of the bank? Tests that used it keep their copy.">Take out</button></form>@endif</section>
@include('questions._math')
@endsection
