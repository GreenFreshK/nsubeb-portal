@extends('layout')
@section('title', 'Subject choices')
@section('body')
<x-page-header title="Subject choices" :subtitle="$class->name.': which of the optional subjects each learner takes this session'"><x-button href="/marks?class={{ $class->id }}" variant="secondary" icon="arrow-left">Marks entry</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if(! $choices)<x-card><x-empty icon="book-open" title="Nothing to choose">This class offers one subject in each group, so every learner takes it.</x-empty></x-card>
@else<form method="post" class="card">@csrf<input type="hidden" name="class" value="{{ $class->id }}"><p class="muted">A learner sees marks, tests and lessons only for the subjects set here. Religious studies follows the learner's religion until you choose.</p>
<div class="mk-wrap"><table class="mk-grid"><thead><tr><th class="mk-who">Learner</th>@foreach($choices as $c)<th>{{ $c->name }}</th>@endforeach</tr></thead><tbody>
@foreach($roster as $p)<tr><td class="mk-who"><strong>{{ $p->surname }}, {{ $p->first_name }}</strong><small>{{ $p->identifier }}</small></td>@foreach($choices as $code => $c)<td>@for($i = 0; $i < $c->choose; $i++)@php $now = array_values(array_intersect($offered[$p->id], $c->subjects))[$i] ?? null; @endphp<select name="take[{{ $p->id }}][{{ $code }}][]" data-plain aria-label="{{ $c->name }}, {{ $p->surname }}"><option value="">Not chosen</option>@foreach($c->subjects as $s)<option value="{{ $s }}" @selected($now === $s)>{{ $subjects[$s]->name }}</option>@endforeach</select>@endfor</td>@endforeach</tr>@endforeach</tbody></table></div>
<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save choices</button></div></form>@endif
@endsection
