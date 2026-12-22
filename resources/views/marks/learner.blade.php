@extends('layout')
@section('title', 'Marks of one learner')
@section('body')
@php $byComment = App\Results::isComments($scheme); $open = ! $closed && $state === 'draft' && $scheme; @endphp
<x-page-header title="One learner, all subjects" :subtitle="$class->name.' · '.$term->name"><x-button href="/marks?class={{ $class->id }}&term={{ $term->id }}" variant="secondary" icon="arrow-left">Marks lists</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<x-card><form method="get" class="ll-filter"><input type="hidden" name="class" value="{{ $class->id }}"><input type="hidden" name="term" value="{{ $term->id }}"><label>Learner<select name="person" data-searchable data-autosubmit>@foreach($roster as $x)<option value="{{ $x->id }}" @selected($p && $x->id === $p->id)>{{ $x->surname }}, {{ $x->first_name }} ({{ $x->identifier }})</option>@endforeach</select></label><button class="btn btn-secondary">Open</button></form></x-card>
@if(! $p || ! $scheme)<x-card><x-empty icon="users" title="No learner to show">No learner is placed in this class in this term.</x-empty></x-card>
@else
@if($closed || $state !== 'draft')<x-alert type="warning">{{ $closed ?: "The results of this class are $state, so the marks are locked." }}</x-alert>@endif
<form method="post" class="card">@csrf<input type="hidden" name="class" value="{{ $class->id }}"><input type="hidden" name="term" value="{{ $term->id }}"><input type="hidden" name="person" value="{{ $p->id }}">
<div class="mk-person"><x-avatar :name="$p->first_name.' '.$p->surname"/><span><strong>{{ $p->surname }}, {{ $p->first_name }}</strong><small>{{ $p->identifier }} @if($row && $row['average'] !== null) · Average {{ App\Results::fmt($row['average']) }}% @endif</small></span></div>
<div class="mk-wrap"><table class="mk-grid"><thead><tr><th class="mk-who">Subject</th>@if($byComment)<th>Comment</th><th>Grade</th>@else @foreach($scheme['components'] as $c)<th class="mk-col">{{ $c['name'] }} <small>/{{ App\Marks::num($c['max']) }}</small></th>@endforeach<th class="n">Total</th><th>Grade</th>@endif</tr></thead><tbody>
@foreach($subjects as $s)@php $mine = $scores[$s->id] ?? collect(); $x = $row['subjects'][$s->id] ?? null; @endphp<tr><td class="mk-who"><strong>{{ $s->name }}</strong></td>
@if($byComment)<td><textarea name="score[{{ $s->id }}][note]" rows="2" maxlength="300" aria-label="Comment, {{ $s->name }}" @disabled(! $open)>{{ old("score.$s->id.note", $mine['comment']->note ?? '') }}</textarea></td><td><select name="score[{{ $s->id }}][comment]" data-plain aria-label="Grade, {{ $s->name }}" @disabled(! $open)><option value="">No grade</option>@foreach($scheme['bands'] as $g)<option value="{{ $g['key'] }}" @selected(isset($mine['comment']) && $mine['comment']->score !== null && (int) $mine['comment']->score === (int) $g['key'])>{{ $g['grade'] }}</option>@endforeach</select></td>
@else @foreach($scheme['components'] as $c)<td class="mk-col"><input name="score[{{ $s->id }}][{{ $c['code'] }}]" data-max="{{ App\Marks::num($c['max']) }}" maxlength="6" autocomplete="off" value="{{ old("score.$s->id.{$c['code']}", App\Marks::show($mine[$c['code']] ?? null)) }}" aria-label="{{ $c['name'] }}, {{ $s->name }}" @disabled(! $open)></td>@endforeach<td class="n">{{ App\Results::fmt($x['total'] ?? null) }}</td><td>{{ $x['grade'] ?? '' }}</td>@endif</tr>@endforeach</tbody></table></div>
@if($open)<div class="ba-foot"><span class="muted">A = absent, X = exempt, empty = no mark yet.</span><button class="btn btn-success"><x-icon name="check"/>Save marks</button></div>@endif</form>
@endif
@endsection
