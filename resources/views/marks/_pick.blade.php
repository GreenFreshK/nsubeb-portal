{{-- Choose the term, class and subject once. Only the user's own classes and subjects are listed. --}}
<x-card><form method="get" action="/marks" class="ll-filter mk-pick">
@if($schools->count() > 1)<label>School<select name="school" data-searchable data-autosubmit data-clears="class,subject">@foreach($schools as $s)<option value="{{ $s->id }}" @selected((int) $s->id === $school)>{{ $s->name }}</option>@endforeach</select></label>@endif
<label>Term<select name="term" data-plain data-autosubmit data-clears="class,subject">@foreach($terms as $t)<option value="{{ $t->id }}" @selected($term && $t->id === $term->id)>{{ $t->name }}, {{ $t->session_name }}{{ $t->eligible ? ' (current)' : '' }}</option>@endforeach</select></label>
<label>Class<select name="class" data-autosubmit data-clears="subject"><option value="">All my classes</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($class && $c->id === $class->id)>{{ $c->name }}</option>@endforeach</select></label>
@if($class)<label>Subject<select name="subject" data-autosubmit><option value="">All my subjects</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected($subject && $s->id === $subject->id)>{{ $s->name }}</option>@endforeach</select></label>@endif
<button class="btn btn-secondary"><x-icon name="funnel"/>Open</button></form></x-card>
