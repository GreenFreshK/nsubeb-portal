@extends('layout')
@section('title', 'Assistant answers')
@section('body')
<link rel="stylesheet" href="/chat.css">
<x-page-header title="Assistant answers" subtitle="Teach the assistant. It answers visitors only from what is written here."/>
@unless($bot)<x-alert type="warning">The assistant is switched off under Chat settings. People answer every chat.</x-alert>@endunless
<x-alert type="info">{{ $ai ? 'An AI service words the replies from these answers. What learners write is never sent to it.' : 'The assistant gives these answers word for word. An AI service can word them more naturally when KEMIS switches it on under AI settings.' }}</x-alert>

<x-card><h2>Try the assistant</h2>
<form method="get" class="ll-filter"><label>Ask as a visitor would<input name="try" maxlength="500" value="{{ $try }}" placeholder="e.g. my daughter lost her card" required></label><button class="btn btn-secondary"><x-icon name="sparkles"/>Ask</button></form>
@if($trial)<div class="wd-try"><div class="wc-b theirs"><span class="wc-by">Assistant</span><span class="wc-text">{{ $trial[0] }}</span></div>
@if($trial[2])<p class="muted">It would also offer: {{ implode(' · ', $trial[2]) }}</p>@endif
@if($trial[3] === 'miss')<p class="muted">It does not know this. Write an answer below.</p>@endif</div>@endif</x-card>

@if($missed)<x-card><h2>Questions it could not answer ({{ $missed }})</h2><p class="muted">Write an answer once, and the assistant knows it from then on.</p>
<div class="table-wrap plain"><table><thead><tr><th>Question</th><th>When</th><th>Actions</th></tr></thead><tbody>
@foreach($misses as $m)<tr><td>{{ $m->question }}</td><td>{{ \Illuminate\Support\Carbon::parse($m->created_at)->timezone('Africa/Lagos')->format('j M, H:i') }}</td><td><div class="wd-rowform"><a class="btn btn-sm" href="/support/answers?question={{ $m->id }}#answer">Write an answer</a><form method="post" action="/support/answers">@csrf<input type="hidden" name="id" value="{{ $m->id }}"><button class="btn btn-secondary btn-sm" name="action" value="skip">Not needed</button></form></div></td></tr>@endforeach
</tbody></table></div></x-card>@endif

<section class="card" id="answer"><h2>{{ $edit ? 'Change an answer' : 'Add an answer' }}</h2>
<form method="post" action="/support/answers">@csrf<input type="hidden" name="action" value="save">@if($edit)<input type="hidden" name="id" value="{{ $edit->id }}">@endif @if($from)<input type="hidden" name="from" value="{{ $from->id }}">@endif
<label>Question<input name="question" maxlength="200" value="{{ old('question', $edit->question ?? \Illuminate\Support\Str::limit($from->question ?? '', 200, '')) }}" required></label>
<label>Answer<textarea name="answer" rows="4" maxlength="1500" required>{{ old('answer', $edit->answer ?? '') }}</textarea></label>
<label>Other words people use for it (optional)<textarea name="words" rows="2" maxlength="1500" placeholder="e.g. card missing, replace card, print card">{{ old('words', $edit->words ?? '') }}</textarea></label>
<button class="btn"><x-icon name="check"/>Save</button>@if($edit || $from) <a class="btn btn-secondary" href="/support/answers">Cancel</a>@endif</form></section>

<x-card><h2>What it knows ({{ $rows->where('active', 1)->count() }})</h2>
<div class="table-wrap plain"><table><thead><tr><th>Question and answer</th><th class="n">Used</th><th class="n">Helped</th><th class="n">Asked for a person after it</th><th>Actions</th></tr></thead><tbody>
@foreach($rows as $a)@php $n = $counts->get($a->id); @endphp<tr><td><strong>{{ $a->question }}</strong>@unless($a->active) <small class="muted">(not used)</small>@endunless<br><span class="muted">{{ $a->answer }}</span></td><td class="n">{{ $a->used }}</td><td class="n">{{ (int) ($n->helped ?? 0) }}</td><td class="n">{{ (int) ($n->person ?? 0) }}</td>
<td><div class="wd-rowform"><a class="btn btn-secondary btn-sm" href="/support/answers?edit={{ $a->id }}#answer">Change</a><form method="post" action="/support/answers">@csrf<input type="hidden" name="id" value="{{ $a->id }}"><button class="btn btn-secondary btn-sm" name="action" value="{{ $a->active ? 'off' : 'on' }}">{{ $a->active ? 'Stop using' : 'Use again' }}</button></form></div></td></tr>@endforeach
</tbody></table></div></x-card>
@endsection
