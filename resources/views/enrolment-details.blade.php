@extends('layout')
@section('title', 'Dates of birth and parents')
@section('body')
<x-page-header title="Dates of birth and parents" subtitle="Enter the date of birth only. The portal works out the age.">
<x-button href="/enrolment{{ $school ? '?school='.$school->id : '' }}" variant="secondary" icon="chart-column">Enrolment figures</x-button>
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<x-card><form method="get" class="ll-filter">
@if($schools->count() > 1)<label>School<select name="school" data-searchable data-autosubmit><option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>@endif
@if($school)<label>Class<select name="class" data-plain data-autosubmit><option value="">All classes</option>@foreach($classes as $c)<option value="{{ $c->id ?? 'none' }}" @selected($class === (string) ($c->id ?? 'none'))>{{ $c->name ? $c->name.', '.$c->session : 'Not in a class' }} ({{ $c->missing ? $c->missing.' to fill' : 'complete' }})</option>@endforeach</select></label>
<label class="check"><input type="checkbox" name="missing" value="1" @checked($missing)> Only those with something missing</label>@endif
<button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>
@if(! $school)<x-card><x-empty icon="school" title="Choose a school">Pick a school above to see its learners.</x-empty></x-card>
@elseif(! $rows->total())<x-card><x-empty icon="circle-check" title="Nothing to fill in">No learners match, or all of them are complete.</x-empty></x-card>
@else
<form method="post" action="/enrolment/details" class="card">@csrf<input type="hidden" name="school" value="{{ $school->id }}">
<div class="en-table"><table><thead><tr><th class="num">S/N</th><th>Learner</th><th>Class</th><th>Date of birth</th><th class="n">Age</th><th>Parents</th></tr></thead><tbody>
@foreach($rows as $p)<tr><td class="num">{{ $rows->firstItem() + $loop->index }}</td><td><strong>{{ $p->surname }}, {{ $p->first_name }} {{ $p->middle_name }}</strong><br><small class="muted">{{ $p->identifier }}</small></td><td>{{ $p->class ?? 'Not in a class' }}</td>
<td><input type="date" name="birth[{{ $p->id }}]" value="{{ old("birth.$p->id", $p->birth) }}" max="{{ today()->subDay()->toDateString() }}" aria-label="Date of birth of {{ $p->first_name }} {{ $p->surname }}"></td>
<td class="n">{{ $p->birth ? Carbon\Carbon::parse($p->birth)->age : '–' }}</td>
<td><select name="orphan[{{ $p->id }}]" data-plain aria-label="Parents of {{ $p->first_name }} {{ $p->surname }}"><option value="">Not recorded</option>@foreach($orphans as $o)<option value="{{ $o->id }}" @selected((int) old("orphan.$p->id", $p->orphan) === (int) $o->id)>{{ $o->name }}</option>@endforeach</select></td></tr>@endforeach
</tbody></table></div>
<div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }}. Save before going to another page.</span><x-pagination :rows="$rows"/></div>
<div class="bh-foot"><button class="btn btn-success"><x-icon name="check"/>Save</button></div></form>
@endif
@endsection
