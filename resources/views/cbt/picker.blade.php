@extends('layout')
@section('title', 'Questions of the test')
@section('body')
{{-- The questions of a test (C57, owner request): a teacher writes questions here in a window and each one joins the test at
     once. Practice of a school uses only its own questions (SUBEB's are already in the learners' practice); an assessed
     test may also take SUBEB's questions. --}}
@php
    $practice = $t->kind === 'practice';
    $mine = $rows->whereIn('id', $chosen)->count();
    $letters = App\Questions::LETTERS;
@endphp
<x-page-header :title="'Questions of '.$t->title" :subtitle="($practice ? 'Practice' : 'Assessed test').' · '.$names[$t->level].' · '.$names[$t->subject].($t->week ? ' · week '.$t->week : '')"><x-button href="/cbt/tests/{{ $t->id }}" variant="secondary" icon="arrow-left">The test</x-button></x-page-header>

@if($writing)
<section class="card qw-start">
<div><h2>{{ count($chosen) }} {{ Str::plural('question', count($chosen)) }} in this test</h2>
<p class="muted">@if($practice)Write your own questions for your class. SUBEB's practice questions are already open to your learners, so they are not listed here.@else Write your own questions, tick SUBEB's questions below, or both.@endif</p></div>
<button type="button" class="btn btn-primary btn-lg" data-open="qw-modal"><x-icon name="plus"/>Write a question</button>
</section>
<x-modal id="qw-modal" title="Write a question" class="modal-wide" :data-auto-open="session('write_again') || ($errors->any() && old('for_test')) ? '1' : null">
<form method="post" action="/questions" enctype="multipart/form-data" class="qf qw-form">@csrf
<input type="hidden" name="scope" value="school"><input type="hidden" name="unit" value="{{ $t->unit_id }}"><input type="hidden" name="pair" value="{{ $pair }}"><input type="hidden" name="term" value="{{ $t->term }}"><input type="hidden" name="for_test" value="{{ $t->id }}">
@php $match = $items->first(fn ($i) => (int) $i->week === (int) $t->week && (! $t->day || (int) $i->day === (int) $t->day)); @endphp
@if($match)<input type="hidden" name="item_id" value="{{ $match->id }}">@else<input type="hidden" name="week" value="{{ $t->week }}"><input type="hidden" name="topic" value="{{ $t->topic }}">@endif
<label>Type of question<select name="type" data-question-type data-plain>@foreach(['single' => 'Choose one answer', 'boolean' => 'True or false', 'short' => 'Short answer', 'multiple' => 'Choose more than one', 'numeric' => 'A number'] as $k => $v)<option value="{{ $k }}" @selected(old('type', 'single') === $k)>{{ $v }}</option>@endforeach</select></label>
<label for="qw-body">Question</label><textarea id="qw-body" name="body" rows="3" maxlength="6000" required placeholder="e.g. Which of these is a naming word?">{{ old('body') }}</textarea>
<fieldset data-types="single multiple"><legend>Answers: tick the correct one</legend>@foreach(range(0, 3) as $i)<div class="qw-option"><label class="check" title="Correct"><input type="radio" data-correct name="correct[]" value="{{ $i }}" @checked(in_array($i, array_map('intval', old('correct', [0]))))><b>{{ $letters[$i] }}</b><span class="sr-only">is correct</span></label><input name="option[{{ $i }}]" maxlength="1500" aria-label="Answer {{ $letters[$i] }}" value="{{ old("option.$i") }}" placeholder="Answer {{ $letters[$i] }}"></div>@endforeach</fieldset>
<fieldset data-types="boolean" hidden><legend>The correct answer</legend><label class="check"><input type="radio" name="truth" value="1" @checked(old('truth', '1') === '1')>True</label><label class="check"><input type="radio" name="truth" value="0" @checked(old('truth') === '0')>False</label></fieldset>
<div data-types="short" hidden><label>Accepted answers, one on each line<textarea name="accepted" rows="2" maxlength="3000">{{ old('accepted') }}</textarea></label></div>
<div class="grid" data-types="numeric" hidden><x-input name="value" label="Correct number" maxlength="20"/><x-input name="tolerance" label="Give or take" maxlength="20" value="0"/></div>
<details><summary>More: explanation, marks, picture</summary>
<label>Explanation shown after the answer<textarea name="explanation" rows="2" maxlength="6000">{{ old('explanation') }}</textarea></label>
<div class="grid"><x-input name="marks" type="number" step="0.5" min="0.5" max="20" label="Marks" :value="old('marks', 1)"/><x-select name="difficulty" label="Difficulty" :options="App\Questions::DIFFICULTY" :selected="old('difficulty', 'medium')" data-plain/></div>
<div class="qf-pic"><x-file name="image" label="Picture (PNG, JPEG or WebP)" accept="image/png,image/jpeg,image/webp"/><x-input name="alt" label="Describe the picture in words" maxlength="200"/></div>
</details>
<div class="page-actions"><button class="btn btn-secondary" name="then" value="another"><x-icon name="plus"/>Add and write another</button><button class="btn btn-primary" name="then" value="save"><x-icon name="check"/>Add to the test</button></div>
</form></x-modal>
@endif

@if(! $practice || ! $writing)<x-card><form method="get" class="ll-filter">@if($writing)<label>From<select name="from" data-plain><option value="">SUBEB and my school</option><option value="central" @selected($from === 'central')>SUBEB's questions</option><option value="school" @selected($from === 'school')>My school's questions</option></select></label>@endif<label>Term<select name="term" data-plain><option value="">All</option>@foreach(App\AcademicCalendar::TERM_NAMES as $k => $v)<option value="{{ $k }}" @selected((int) ($f['term'] ?? 0) === $k)>{{ $v }}</option>@endforeach</select></label><label>Week<input type="number" name="week" min="1" max="20" value="{{ $f['week'] ?? '' }}"></label><label>Type<select name="type" data-plain><option value="">All</option>@foreach(App\Questions::TYPES as $k => $v)<option value="{{ $k }}" @selected(($f['type'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></label><label>Difficulty<select name="difficulty" data-plain><option value="">All</option>@foreach(App\Questions::DIFFICULTY as $k => $v)<option value="{{ $k }}" @selected(($f['difficulty'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></label><button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>@endif

@if($rows->isEmpty())<x-card><x-empty icon="list-checks" :title="$writing ? 'No questions yet' : 'No questions to choose from'">@if($writing)Press "Write a question" to add the first one.@else Only questions that are ready or published can be used. <a href="/questions?scope={{ $t->scope }}&unit={{ $t->unit_id }}">Open the question bank</a>@endif</x-empty></x-card>
@else<form method="post" class="card">@csrf
<h2>{{ $practice && $writing ? 'Questions of the test' : 'Questions to choose from' }}</h2>
<p class="muted">Ticked questions are in the test. Untick one to take it out, then save.</p>
<div class="grid"><label>Every learner gets<select name="pick" data-plain><option value="fixed" @selected($t->pick !== 'random')>The same questions</option><option value="random" @selected($t->pick === 'random')>Some of them, drawn by chance</option></select></label><label>Questions for each learner (when drawn by chance)<input type="number" name="draw" min="1" max="{{ App\Cbt::MOST }}" value="{{ old('draw', $t->draw) }}"></label></div>
<div class="table-wrap plain"><table><thead><tr><th><input type="checkbox" data-all="questions[]" aria-label="Tick all"></th><th>Question</th><th>Type</th><th>Place</th><th class="n">Marks</th><th>From</th></tr></thead><tbody>@foreach($rows->sortByDesc(fn ($x) => in_array((int) $x->id, array_map('intval', $chosen))) as $x)<tr><td><input type="checkbox" id="pick-{{ $x->id }}" name="questions[]" value="{{ $x->id }}" @checked(in_array((int) $x->id, array_map('intval', old('questions', $chosen))))></td><td><label for="pick-{{ $x->id }}" class="rich pk-label">{{ App\RichText::plain($x->body, 160) ?: 'Picture question' }}</label>@if($x->image) <x-icon name="image"/>@endif</td><td>{{ App\Questions::TYPES[$x->type] }}<br><small class="muted">{{ App\Questions::DIFFICULTY[$x->difficulty] }}</small></td><td>{{ App\AcademicCalendar::TERM_NAMES[$x->term] ?? '-' }}{{ $x->week ? ', week '.$x->week : '' }}<br><small class="muted">{{ $x->topic }}</small></td><td class="n">{{ App\Marks::num($x->marks) }}</td><td>{{ $x->scope === 'central' ? 'SUBEB' : 'My school' }}</td></tr>@endforeach</tbody></table></div>
<div class="ba-foot pk-foot"><span><b data-ticked>0</b> ticked</span><button class="btn btn-success"><x-icon name="check"/>Save the questions</button></div></form>@endif
@include('questions._math')
@endsection
