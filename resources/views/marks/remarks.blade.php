@extends('layout')
@section('title', 'Comments and behaviour')
@section('body')
@php $open = ! $closed && $sheet->state === 'draft' && $allowed; $rate = $on('behaviour') && $behaviours->isNotEmpty() && $scheme['behaviour_scale']; $write = $on('teacher_comment'); @endphp
<x-page-header title="Comments, behaviour and attendance" :subtitle="$class->name.' · '.$term->name"><x-button href="/marks?class={{ $class->id }}&term={{ $term->id }}" variant="secondary" icon="arrow-left">Marks lists</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if(! $allowed)<x-alert type="info">The class teacher fills this page. You can read it.</x-alert>@elseif($closed || $sheet->state !== 'draft')<x-alert type="warning">{{ $closed ?: "The results of this class are $sheet->state, so this page is locked." }}</x-alert>@endif
<form method="post" action="/results" class="card">@csrf<input type="hidden" name="action" value="behaviour"><input type="hidden" name="kind" value="teacher"><input type="hidden" name="from" value="marks"><input type="hidden" name="class" value="{{ $class->id }}"><input type="hidden" name="term" value="{{ $term->id }}">
@if($rate)<p class="muted">Rate each behaviour from 1 to {{ $scheme['behaviour_scale'] }}, the highest being the best.</p>@endif
<div class="mk-wrap"><table class="mk-grid"><thead><tr><th class="mk-who">Learner</th><th class="n">Average</th><th class="n">Present</th>@if($rate)@foreach($behaviours as $t)<th class="mk-trait">{{ $t->name }}</th>@endforeach @endif @if($write)<th class="mk-words">Class teacher's comment</th>@endif</tr></thead><tbody>
@foreach($roster as $p)@php $avg = $res['learners'][$p->id]['average'] ?? null; $ready = App\Behaviour::suggestions($bank, 'teacher', $avg); @endphp<tr><td class="mk-who"><strong>{{ $p->surname }}, {{ $p->first_name }}</strong><small>{{ $p->identifier }}</small></td><td class="n">{{ App\Results::fmt($avg) }}</td><td class="n">{{ $attendance[$p->id]['marked'] ? $attendance[$p->id]['present'].' of '.($opened ?: $attendance[$p->id]['marked']) : '-' }}</td>
@if($rate)@foreach($behaviours as $t)<td class="mk-trait"><input type="number" min="1" max="{{ $scheme['behaviour_scale'] }}" name="rating[{{ $p->id }}][{{ $t->id }}]" value="{{ $ratings[$p->id][$t->id] ?? '' }}" aria-label="{{ $t->name }}, {{ $p->surname }}" @disabled(! $open)></td>@endforeach @endif
@if($write)<td class="mk-words"><div class="suggest"><input name="comment[{{ $p->id }}]" maxlength="500" value="{{ $comments[$p->id] ?? '' }}" aria-label="Comment for {{ $p->surname }}" @disabled(! $open)>@if($ready && $open)<select data-plain data-ready-comment aria-label="Ready comments for {{ $p->surname }}"><option value="">Use a ready comment</option>@foreach($ready as $words)<option>{{ $words }}</option>@endforeach</select>@endif</div></td>@endif</tr>@endforeach</tbody></table></div>
<p class="muted">Attendance comes from the class registers of the term.</p>
@if($open && ($rate || $write))<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save</button></div>@endif</form>
@endsection
