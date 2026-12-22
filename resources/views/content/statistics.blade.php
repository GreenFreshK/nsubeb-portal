@extends('layout')
@section('title', 'Question statistics')
@section('body')
<x-page-header title="Question statistics" subtitle="How learners answer SUBEB's questions. Only the first answer of each learner counts.">@if($canExport)<x-export-buttons :query="$f"/>@endif</x-page-header>
@if($pairs)<x-card><form method="get" class="ll-filter"><label>Class and subject<select name="pair" data-autosubmit data-searchable>@foreach($pairs as $k => $v)<option value="{{ $k }}" @selected($k === $f['pair'])>{{ $v }}</option>@endforeach</select></label><button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>@endif
@php
    $counted = array_values(array_filter($result->rows, fn ($x) => $x['right'] !== '-'));
    usort($counted, fn ($a, $b) => (float) $a['right'] <=> (float) $b['right']);
@endphp
@if($counted)<section class="card"><h2>Hardest questions first</h2><div class="bars-wrap">{!! App\Reports\Screen::bars($d, array_slice($counted, 0, 15)) !!}</div></section>@endif
<section class="card">@if(! $result->rows)<x-empty icon="chart-column" title="No published questions yet">Figures show here when learners answer published questions.</x-empty>@else<p class="muted">Discrimination runs from -1 to 1. A good question is answered better by strong learners: 0.2 or more. Below 0, check the answer key. At least {{ App\Reports\QuestionStatistics::FEWEST }} learners are needed.</p><div class="table-wrap plain"><table><thead><tr>@foreach($result->columns as $k => $c)<th @class(['n' => in_array($k, ['answers', 'right', 'split'])])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>@foreach($result->rows as $x)<tr><td><a class="rich" href="/content/question/{{ $x['_id'] }}">{{ $x['name'] }}</a></td><td>{{ $x['topic'] }}</td><td>{{ $x['type'] }}</td><td class="n">{{ $x['answers'] }}</td><td class="n">{{ $x['right'] }}</td><td class="n">{{ $x['split'] }}</td><td>{{ $x['advice'] }}</td></tr>@endforeach</tbody></table></div><p class="fingerprint">Fingerprint {{ $result->fingerprint }} · {{ $result->stamp() }}</p>@endif</section>
@if($imports->isNotEmpty())<section class="card"><h2>Import history</h2><div class="table-wrap plain"><table><thead><tr><th>When</th><th>By</th><th>File</th><th>Class and subject</th><th class="n">Found</th><th class="n">With problems</th><th class="n">Saved</th><th>State</th></tr></thead><tbody>@foreach($imports as $x)<tr><td>{{ date('j M Y, H:i', strtotime($x->created_at)) }}</td><td>{{ $x->by }}</td><td>{{ $x->name }}<br><small class="muted">{{ App\QuestionImport::METHODS[$x->method] }}</small></td><td>{{ $x->level_name }}, {{ $x->subject_name }}</td><td class="n">{{ $x->found }}</td><td class="n">{{ $x->bad }}</td><td class="n">{{ $x->saved }}</td><td>{{ $x->state === 'preview' ? 'Waiting' : ucfirst($x->state) }}</td></tr>@endforeach</tbody></table></div></section>@endif
<div class="ch-tip" id="ch-tip" role="status" hidden></div><script defer src="/charts.js"></script>
@include('questions._math')
@endsection
