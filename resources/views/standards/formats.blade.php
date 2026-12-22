@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
@php $labels = App\ResultFormat::options(); $archive = App\ResultFormat::archive($formats);
$marks = fn ($v) => $v->cas ? collect($v->cas)->map(fn ($m, $i) => 'CA '.($i + 1).": $m")->push("Exam: $v->exam")->join(', ') : 'Comment results'; @endphp
<x-card title="Result formats">
<p class="muted">To change a level's results, use its <strong>Change format</strong> button: marks or comments, the number of CAs, the marks and what the report card shows. Each session keeps its own format. A new session takes the newest one by itself, so you only come here when you want something different.</p>
<div class="gs-list">
@foreach($formats as $l)@php $now = $l->live ?? $l; $ready = (bool) $l->live; @endphp
<section class="gs-card"><header><div><h3>{{ $l->name }}</h3><span class="muted">@if($l->grading)Graded with {{ $l->grading->title }}@else<a href="/standards/grading">No grading system yet</a>@endif</span></div>
<span class="pill pill-{{ $ready ? 'open' : 'planned' }}">{{ $ready ? 'In use' : 'Not set yet' }}</span></header>
@if($ready && $now->cas)<p class="rf-total"><strong>{{ count($now->cas) }} {{ count($now->cas) === 1 ? 'CA' : 'CAs' }} + Exam</strong></p>
<ul class="gs-grades">@foreach($now->cas as $m)<li><strong>CA {{ $loop->iteration }}</strong><span>{{ $m }}</span></li>@endforeach<li><strong>Exam</strong><span>{{ $now->exam }}</span></li></ul>
@elseif($ready)<p class="rf-total"><strong>Comment results</strong></p><p class="muted">Teachers write a comment for each subject and choose a grade.</p>@endif
@if($ready)<p class="muted rf-shows">Shows: {{ collect($now->options)->map(fn ($o) => preg_replace('/ \(.*\)$/', '', $labels[$o][0]))->join(', ') ?: 'nothing extra' }}</p>@endif
@if($l->next)<p class="rf-note"><strong>New format, from the session after {{ $l->next->after }}.</strong> {{ $marks($l->next) }}. <button type="button" class="link-btn" data-open="card-{{ $l->next->id }}">Preview</button></p>@endif
<footer class="row-actions"><x-button type="button" size="sm" data-open="edit-{{ $l->code }}">{{ $l->format ? 'Change format' : 'Set up' }}</x-button>@if($ready) <x-button type="button" size="sm" variant="secondary" data-open="card-{{ $now->id }}">Preview report card</x-button>@endif</footer></section>
@endforeach
</div>
</x-card>
<x-card title="Format of each session (archive)">
<p class="muted">Learners always see the reports of a session in that session's format, whatever you change later.</p>
<div class="table-wrap"><table><thead><tr><th>Session</th>@foreach($formats as $l)<th>{{ $l->name }}</th>@endforeach</tr></thead><tbody>
<tr><td><strong>Next new session</strong><br><span class="pill pill-planned">Automatic</span></td>@foreach($formats as $l)<td>@if($l->format){{ $marks($l) }}<br><button type="button" class="link-btn" data-open="card-{{ $l->format->id }}">View report card</button>@else Not set yet @endif</td>@endforeach</tr>
@foreach($archive as $row)<tr><td><strong>{{ $row->name }}</strong><br><span class="pill pill-{{ ['Current' => 'open', 'Archived' => 'closed', 'Coming' => 'planned'][$row->state] }}">{{ $row->state }}</span></td>
@foreach($row->formats as $v)<td>@if($v){{ $marks($v) }}<br><button type="button" class="link-btn" data-open="card-{{ $v->id }}">View report card</button>@else Not set yet @endif</td>@endforeach</tr>@endforeach</tbody></table></div>
</x-card>
@foreach($formats as $l)@php $back = $errors->any() && old('education') === $l->code; @endphp
<x-modal id="edit-{{ $l->code }}" title="{{ $l->name }} result format" class="modal-xl" :data-auto-open="$back">@include('standards._format', ['level' => $l, 'back' => $back])</x-modal>
@foreach($archive->map(fn ($row) => $row->formats[$l->code])->push($l->live, $l->next)->filter()->unique('id') as $v)<x-modal id="card-{{ $v->id }}" title="{{ $l->name }} report card" class="modal-xl">
<p class="muted">Made-up learner. Schools see this layout with their own results.</p>@include('operations.result-card', App\ResultFormat::card($l, $v->id))</x-modal>@endforeach
@endforeach
@endsection
