@extends('layout')
@section('title', 'Enrolment')
@section('body')
@php
$one = $f['school'] ?? null;
$session = $sessions->firstWhere('id', $f['session']);
$school = $one ? $schools->firstWhere('id', $one) : null;
$icons = ['class' => 'presentation', 'area' => 'map', 'age' => 'chart-column', 'ageclass' => 'layers', 'orphan' => 'users-round', 'outcome' => 'trending-up', 'dropout' => 'user-x', 'repeat' => 'rotate-ccw', 'school' => 'school'];
$notes = ['age' => 'Worked out from each date of birth, as at '.date('j F Y', strtotime($day)).'.', 'ageclass' => 'How many learners of each age are in each class.', 'outcome' => 'What became of the learners of the session before, and who left during this one.'];
$empty = ['dropout' => 'No learner has been recorded as dropped out.', 'repeat' => 'No learner is repeating in this session.', 'outcome' => 'No promotion decisions for this session yet.'];
@endphp
<x-page-header title="Enrolment" :subtitle="($school->name ?? ($f['lgea'] ?? null ? $schools->firstWhere('lgea_id', $f['lgea'])->lgea : 'All schools in your area')).' · '.$session->name">
<x-button href="/enrolment/charts?{{ http_build_query($query) }}" variant="success" icon="chart-column">Charts and poster</x-button>
@if($promote)<x-button href="/promotions{{ $one ? '?school='.$one : '' }}" variant="secondary" icon="trending-up">Promotion</x-button>@endif
@if($fill)<x-button href="/enrolment/details{{ $one ? '?school='.$one : '' }}" icon="pencil">Dates of birth and parents</x-button>@endif
</x-page-header>

@include('enrolment-filter', ['path' => '/enrolment'])

<section class="en-figures" aria-label="Enrolment figures">
@foreach([['Total learners', 'total', ''], ['Male', 'male', 'en-male'], ['Female', 'female', 'en-female'], ['Classes', 'classes', ''], ['Orphans', 'orphans', ''], ['Repeaters', 'repeaters', ''], ['Dropouts', 'dropouts', '']] as [$label, $k, $tone])<div class="en-figure {{ $tone }}"><span>{{ $label }}</span><strong>{{ number_format($figures[$k]) }}</strong></div>@endforeach
</section>

@if($figures['waiting'])<x-alert type="warning">{{ number_format($figures['waiting']) }} {{ Str::plural('learner', $figures['waiting']) }} from an earlier session {{ $figures['waiting'] === 1 ? 'is' : 'are' }} not counted yet, because the school has not said who is promoted, repeating or dropped out. @if($promote)<a href="/promotions{{ $one ? '?school='.$one : '' }}">Open promotion</a>@endif</x-alert>@endif
@if($figures['total'] && ($figures['noage'] || $figures['noorphan']))<x-alert type="info">Still missing: {{ collect([$figures['noage'] ? number_format($figures['noage']).' without a date of birth' : null, $figures['noorphan'] ? number_format($figures['noorphan']).' without information about the parents' : null])->filter()->implode(' and ') }}. @if($fill)<a href="/enrolment/details?missing=1{{ $one ? '&school='.$one : '' }}">Fill them in</a>@endif</x-alert>@endif

<div class="en-grid">
@foreach($tables as $key => $t)
<section class="card en-panel {{ in_array($key, ['class', 'area', 'ageclass', 'outcome', 'school'], true) ? 'en-wide' : '' }}" id="{{ $key }}">
<div class="ba-title"><span class="ba-badge"><x-icon :name="$icons[$key]"/></span><div><h2>{{ $t->title }}</h2>@isset($notes[$key])<p class="muted">{{ $notes[$key] }}</p>@endisset</div><x-export-buttons path="enrolment" :query="$query + ['table' => $key]"/></div>
@if(! $t->rows)<p class="muted">{{ $empty[$key] ?? 'No learners yet.' }}</p>@else
@php $most = max(1, ...array_map(fn ($r) => (int) ($r['total'] ?? 0), $t->rows)); $bar = in_array($key, ['age', 'orphan', 'dropout', 'repeat'], true); @endphp
<div class="en-table"><table><thead><tr><th class="num">S/N</th>@foreach($t->columns as $c)<th @class(['n' => $c['type'] === 'int'])>{{ $c['label'] }}</th>@endforeach @if($bar)<th><span class="sr-only">Share</span></th>@endif</tr></thead><tbody>
@foreach($t->rows as $row)<tr><td class="num">{{ $loop->iteration }}</td>@foreach($t->columns as $k => $c)@if($c['type'] === 'int')<td @class(['n', 'en-male' => $k === 'male', 'en-female' => $k === 'female', 'en-total' => $k === 'total', 'en-zero' => ! $row[$k]])>{{ number_format($row[$k]) }}</td>@else<td><strong>{{ $row[$k] }}</strong></td>@endif @endforeach
@if($bar)<td class="en-bar"><progress max="{{ $most }}" value="{{ $row['total'] }}" aria-hidden="true"></progress></td>@endif</tr>@endforeach
</tbody><tfoot><tr><td></td>@foreach($t->columns as $k => $c)<td @class(['n' => $c['type'] === 'int'])>{{ $k === 'name' ? 'Total' : ($c['type'] === 'int' ? number_format($t->totals[$k] ?? 0) : '') }}</td>@endforeach @if($bar)<td></td>@endif</tr></tfoot></table></div>
@endif</section>
@endforeach
</div>
@endsection
