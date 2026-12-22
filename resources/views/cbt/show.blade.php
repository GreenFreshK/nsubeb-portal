@extends('layout')
@section('title', $t->title)
@section('body')
@php $central = $t->scope === 'central'; $draft = in_array($t->state, ['draft', 'returned']); $over = $t->state === 'closed' || ($t->closes_at && now()->greaterThan($t->closes_at)); @endphp
<x-page-header :title="$t->title" :subtitle="App\Cbt::KINDS[$t->kind].' test · '.$names[$t->level].' · '.$names[$t->subject]"><x-button href="{{ $central ? ($canWrite ? '/content?kind=test' : '/cbt') : '/cbt?unit='.$t->unit_id }}" variant="secondary" icon="arrow-left">Back</x-button>
@if($canWrite && $draft)<x-button href="/cbt/tests/{{ $t->id }}/edit" variant="secondary" icon="pencil">Settings</x-button><x-button href="/cbt/tests/{{ $t->id }}/questions" variant="secondary" icon="list-checks">Choose questions</x-button>@endif
@if($t->kind === 'assessed' && $frozen && $classes->isNotEmpty())<x-button href="/cbt/tests/{{ $t->id }}/results" icon="chart-column">Results</x-button>@endif</x-page-header>
<section class="card"><div class="toolbar-row"><x-badge :type="$t->state === 'published' ? ($over ? null : 'success') : ($t->state === 'returned' ? 'danger' : null)">{{ $t->state === 'published' ? ($over ? 'Closed' : 'Open') : App\Content::STATES[$t->state] }}</x-badge>@if($central)<a href="/content/test/{{ $t->id }}">Review steps</a>@endif</div>
<dl class="cb-facts"><div><dt>Term</dt><dd>{{ $term->session_name }}, {{ $term->name }}</dd></div>
<div><dt>Questions</dt><dd>{{ count($questions) }}{{ $t->draw ? ", $t->draw for each learner" : '' }}</dd></div>
<div><dt>Time</dt><dd>{{ $t->minutes ? "$t->minutes minutes" : 'No time limit' }}</dd></div>
<div><dt>Attempts</dt><dd>{{ $t->attempts ?: 'No limit' }}</dd></div>
@if($t->kind === 'assessed')<div><dt>Open</dt><dd>{{ date('j M Y, H:i', strtotime($t->opens_at)) }} to {{ date('j M Y, H:i', strtotime($t->closes_at)) }}</dd></div><div><dt>Fills the column</dt><dd>{{ $column[0] ?? $t->component }}{{ $column ? ' (out of '.App\Marks::num($column[1]).')' : '' }}</dd></div><div><dt>Score that counts</dt><dd>{{ App\Cbt::SCORING[$t->scoring] }}</dd></div><div><dt>Learners see the score</dt><dd>{{ App\Cbt::SHOW[$t->show_score] }}{{ $t->released_at ? ' (released)' : '' }}</dd></div>@endif
<div><dt>For</dt><dd>{{ $groups->isEmpty() ? 'The whole state' : $groups->implode(', ') }}</dd></div><div><dt>Learners done</dt><dd>{{ $sat }}</dd></div></dl>
@if($canWrite || App\Content::reviews())<form method="post" action="/cbt/tests/{{ $t->id }}" class="page-actions">@csrf
@if(! $central && $t->state === 'draft' && $questions)<button class="btn btn-success" name="action" value="open" data-confirm="Open this test to its classes? Its questions cannot be changed after that."><x-icon name="play"/>Open the test</button>@endif
@if(! $central && $t->state === 'draft')<button class="btn btn-secondary" name="action" value="delete" data-confirm="Delete this draft?"><x-icon name="trash-2"/>Delete</button>@endif
@if($t->state === 'published')<button class="btn btn-secondary" name="action" value="close" data-confirm="Close this test now? Attempts still open are handed in.">Close now</button>@endif
@if($t->kind === 'assessed' && $t->show_score === 'release' && ! $t->released_at && $frozen)<button class="btn btn-secondary" name="action" value="release" data-confirm="Let learners see their scores?"><x-icon name="eye"/>Release the scores</button>@endif
@if($central && $canWrite && $t->kind === 'practice' && $t->state === 'published')<button class="btn btn-secondary" name="action" value="clone"><x-icon name="copy"/>Copy to the next session</button>@endif</form>@endif</section>
@if($transfers->isNotEmpty())<x-alert type="success">Scores went into the result sheet for {{ $transfers->count() }} {{ Str::plural('class', $transfers->count()) }}.</x-alert>@endif
<section class="card"><h2>Questions</h2>@if(! $questions)<x-empty icon="list-checks" title="No questions chosen yet">@if($canWrite)<a href="/cbt/tests/{{ $t->id }}/questions">Choose questions</a>@endif</x-empty>@else<ol class="cb-list">@foreach($questions as $q)<li>@include('questions._face', ['q' => $q, 'alts' => $alts])<small class="muted">{{ App\Marks::num($q['marks']) }} {{ Str::plural('mark', (float) $q['marks']) }}{{ $q['topic'] ? ' · '.$q['topic'] : '' }}</small></li>@endforeach</ol>@endif</section>
@include('questions._math')
@endsection
