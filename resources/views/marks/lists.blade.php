@extends('layout')
@section('title', 'Marks entry')
@section('body')
<x-page-header title="Marks entry" :subtitle="$term ? $term->name.', '.$term->session_name : 'Choose a term'">
@if($class && App\Ops::can('classes.all', $class->unit_id))<x-button href="/marks/learner?class={{ $class->id }}&term={{ $term->id }}" variant="secondary" icon="user">One learner, all subjects</x-button>@endif
@if($class)<x-button href="/marks/remarks?class={{ $class->id }}&term={{ $term->id }}" variant="secondary" icon="notebook-pen">Comments and behaviour</x-button>@endif
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@include('marks._pick')
@if($lists->isEmpty())<x-card><x-empty icon="pencil-line" title="No marks lists here">You have no class with subjects in this term. The school sets class subjects and teachers under Class subjects.</x-empty></x-card>
@else
<section class="en-figures" aria-label="Progress">@foreach([['Marks lists', $lists->count(), ''], ['Complete', $lists->where('state', 'complete')->count(), 'mk-good'], ['Partly entered', $lists->where('state', 'partial')->count(), 'mk-mid'], ['Not started', $lists->where('state', 'none')->count(), '']] as [$label, $n, $c])<div class="en-figure {{ $c }}"><span>{{ $label }}</span><strong>{{ $n }}</strong></div>@endforeach</section>
@if($class)<section class="card ll-rule"><div><h2>All subjects of {{ $class->name }} in one Excel file</h2><p class="muted">One sheet for each of your subjects. Fill it, then upload the same file here.</p></div>
<div class="page-actions"><a class="btn btn-secondary" href="/marks/excel?all=1&class={{ $class->id }}&term={{ $term->id }}"><x-icon name="download"/>Download</a>
<form method="post" action="/marks/excel" enctype="multipart/form-data" class="mk-file">@csrf<input type="hidden" name="all" value="1"><input type="hidden" name="class" value="{{ $class->id }}"><input type="hidden" name="term" value="{{ $term->id }}"><label class="btn"><x-icon name="upload"/>Upload<input type="file" name="file" accept=".xlsx" required data-send></label><noscript><button>Send</button></noscript></form></div></section>@endif
@foreach($lists->groupBy(fn ($x) => $x->class->id) as $rows)@php $c = $rows->first()->class; @endphp
<section class="card"><div class="card-header"><h2>{{ $c->name }}</h2>@if(! $class)<a href="/marks?class={{ $c->id }}&term={{ $term->id }}">Excel for all subjects, comments and more</a>@endif</div>
<div class="mk-lists">@foreach($rows as $x)<a class="mk-list mk-{{ $x->state }}" href="/marks?class={{ $c->id }}&term={{ $term->id }}&subject={{ $x->subject->id }}"><strong>{{ $x->subject->name }}</strong>
<span>{{ ['complete' => 'Complete', 'partial' => 'Partly entered', 'none' => 'Not started'][$x->state] }}</span><progress max="{{ max(1, $x->learners) }}" value="{{ $x->done }}" aria-label="{{ $x->subject->name }}"></progress><small>{{ $x->done }} of {{ $x->learners }} learners done</small></a>@endforeach</div></section>@endforeach
@endif
<script defer src="/marks.js"></script>
@endsection
