@extends('layout')
@section('title', 'Put scores in the result sheet')
@section('body')
@php $clash = count(array_filter($rows, fn ($x) => $x['conflict'])); @endphp
<x-page-header title="Put scores in the result sheet" :subtitle="$t->title.' · '.$class->name.' · '.$name.' out of '.App\Marks::num($max)"><x-button href="/cbt/tests/{{ $t->id }}/results?class={{ $class->id }}" variant="secondary" icon="arrow-left">Results</x-button></x-page-header>
<x-alert type="info">This is done once for each class. Learners who did not take the test are left empty, not given zero.</x-alert>
@if($clash)<x-alert type="warning">{{ $clash }} {{ Str::plural('learner', $clash) }} already {{ $clash === 1 ? 'has' : 'have' }} a different mark in this column. Choose what to do below.</x-alert>@endif
<form method="post" class="card">@csrf
<div class="table-wrap plain"><table><thead><tr><th>Learner</th><th class="n">Test</th><th class="n">Already there</th><th class="n">{{ $name }} (out of {{ App\Marks::num($max) }})</th></tr></thead><tbody>@foreach($people as $p)@php $x = $rows[$p->id] ?? null; @endphp<tr @class(['cb-clash' => $x['conflict'] ?? false])><td><strong>{{ $p->surname }}, {{ $p->first_name }}</strong><br><small class="muted">{{ $p->identifier }}</small></td><td class="n">{{ $x ? number_format($x['share'] * 100, 1).'%' : 'Not taken' }}</td><td class="n">{{ $x ? ($x['old'] === '' ? '-' : $x['old']) : '' }}</td><td class="n"><strong>{{ $x['value'] ?? '' }}</strong>@if($x['conflict'] ?? false) <x-badge type="warning">Different</x-badge>@endif</td></tr>@endforeach</tbody></table></div>
@if($clash)<fieldset><legend>Where a different mark is already there</legend><label class="check"><input type="radio" name="conflict" value="keep" required @checked(old('conflict') === 'keep')>Keep the mark that is there</label><label class="check"><input type="radio" name="conflict" value="replace" required @checked(old('conflict') === 'replace')>Replace it with the test score</label></fieldset><x-input name="reason" label="Reason" required minlength="5" maxlength="240"/>@endif
<div class="ba-foot"><span class="muted">{{ count($rows) }} {{ Str::plural('learner', count($rows)) }} took the test</span><button class="btn btn-success" @disabled(! $rows)><x-icon name="check"/>Put them in the sheet</button></div></form>
@endsection
