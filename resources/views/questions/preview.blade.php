@extends('layout')
@section('title', 'Check the questions')
@section('body')
@php $good = count(array_filter($questions, fn ($q) => ! $q['problems'])); @endphp
<x-page-header title="Check the questions" :subtitle="$names[$i->level].' · '.$names[$i->subject].' · '.App\AcademicCalendar::TERM_NAMES[$term].' · '.$i->name"/>
@if($i->state !== 'preview')<x-alert type="info">This import is finished: {{ $i->saved }} of {{ $i->found }} question(s) were saved. <a href="/questions/import?scope={{ $i->scope }}&unit={{ $i->unit_id }}">Bring more</a></x-alert>
@else
<x-alert :type="$i->method === 'ai' ? 'warning' : 'info'">{{ $i->method === 'ai' ? 'These were read by AI and can be wrong. Compare each one with the paper, correct it, then tick it.' : 'Nothing has been saved yet. Look through the questions, then choose Save.' }}</x-alert>
<form method="post" id="take" class="card qp-bar">@csrf<label class="check"><input type="checkbox" data-pick-all @checked($i->method !== 'ai')>All good questions</label><span class="ba-counts"><span class="ba-total">{{ count($questions) }} found</span><span class="ba-filled"><b>{{ $good }}</b> good</span><span class="mk-bad"><b>{{ count($questions) - $good }}</b> to correct</span></span><span class="page-actions"><button class="btn btn-secondary" name="action" value="discard" data-confirm="Throw this import away?">Discard</button><button class="btn btn-success" name="action" value="save" @disabled(! $good)><x-icon name="check"/>Save the ticked questions</button></span></form>
@foreach($questions as $n => $q)<section class="card qp {{ $q['problems'] ? 'is-bad' : '' }}" id="q{{ $n }}"><div class="qp-head"><label class="check"><input type="checkbox" form="take" name="take[]" value="{{ $n }}" @checked(! $q['problems'] && $i->method !== 'ai') @disabled((bool) $q['problems'])><strong>Question {{ $n + 1 }}</strong></label><small class="muted">{{ App\Questions::TYPES[$q['row']['type']] ?? 'Unknown type' }} · {{ App\Marks::num($q['row']['marks']) }} {{ Str::plural('mark', (float) $q['row']['marks']) }}{{ $q['topic'] ? ' · '.$q['topic'] : '' }}{{ $q['week'] ? ' · week '.$q['week'] : '' }}</small></div>
@if($q['problems'])<x-alert type="danger"><ul>@foreach($q['problems'] as $p)<li>{{ $p }}</li>@endforeach</ul></x-alert>@endif
@include('questions._face', ['q' => $q['copy'], 'alts' => $q['pictures']])
<details @if($q['problems']) open @endif><summary>Correct the text</summary><form method="post">@csrf<input type="hidden" name="n" value="{{ $n }}"><textarea name="source" rows="{{ min(16, substr_count($q['source'], "\n") + 2) }}" maxlength="12000" aria-label="Text of question {{ $n + 1 }}">{{ $q['source'] }}</textarea><button class="btn btn-secondary btn-sm" name="action" value="change">Read it again</button></form></details></section>@endforeach
@endif
@include('questions._math')
@endsection
