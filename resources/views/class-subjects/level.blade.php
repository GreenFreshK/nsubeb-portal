@extends('layout')
@section('title', $title)
@section('body')
@php $active = $rows->where('active', 1); @endphp
<div class="cs-head">
<div><h1>{{ $level->name }}</h1><p class="muted">{{ $school->name }} · {{ $level->education_name }}. Every {{ $level->name }} class (arm) inherits these subjects, in every session.</p></div>
<div class="cs-head-actions"><x-button variant="secondary" icon="arrow-left" href="/class-subjects?school={{ $school->id }}">All classes</x-button>
@if($manage)<form method="post" action="/class-subjects" class="inline">@csrf<input type="hidden" name="action" value="curriculum"><input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="level" value="{{ $level->id }}">
<x-button variant="secondary" icon="sparkles" data-confirm="Add the {{ $level->name }} core subjects from the published curriculum? Subjects already assigned stay as they are.">Add from curriculum</x-button></form>
<x-button variant="success" icon="plus" href="/class-subjects/bulk?school={{ $school->id }}&level[]={{ $level->id }}">Add subjects</x-button>@endif</div>
</div>

<div class="stats">
<x-stat label="Subjects" :value="$active->count()" icon="book-open" color="blue" :sub="$rows->where('active', 0)->count().' inactive'"/>
<x-stat label="Core" :value="$active->where('category', 'Core')->count()" icon="circle-check" color="green"/>
<x-stat label="Optional" :value="$active->where('category', 'Optional')->count()" icon="list-checks" color="purple"/>
<x-stat label="Arms this session" :value="$arms->count()" icon="presentation" color="orange" :sub="$session ? 'Session '.$session->name : 'No current session'"/>
</div>

<x-card title="Subjects of {{ $level->name }}">
@if($rows->isEmpty())<x-empty icon="book-open" title="No subjects yet">@if($manage)Use Add subjects, or Add from curriculum to start from the NERDC list.@else The school has not assigned subjects to {{ $level->name }} yet.@endif</x-empty>
@else
@if($manage)<form method="post" action="/class-subjects" id="bulk-subjects">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="level" value="{{ $level->id }}"></form>
<div class="bulk-bar"><label class="check"><input type="checkbox" data-check-all="lvl-subjects"> All</label><span class="muted">With ticked subjects:</span>
<x-button size="sm" variant="secondary" form="bulk-subjects" name="action" value="activate">Activate</x-button>
<x-button size="sm" variant="secondary" form="bulk-subjects" name="action" value="deactivate">Deactivate</x-button>
<x-button size="sm" variant="danger" form="bulk-subjects" name="action" value="delete" data-confirm="Delete only the ticked subjects from {{ $level->name }}? A subject with scores, CBT tests or lesson notes is kept; deactivate it instead.">Delete</x-button></div>@endif
<div class="table-wrap"><table><thead><tr>@if($manage)<th><span class="sr-only">Select</span></th>@endif<th>#</th><th>Subject</th><th>Classification</th><th>Status</th><th>Records</th>@if($manage)<th>Actions</th>@endif</tr></thead><tbody>
@foreach($rows as $s)<tr class="{{ $s->active ? '' : 'is-muted' }}">
@if($manage)<td><input type="checkbox" name="subjects[]" value="{{ $s->subject }}" form="bulk-subjects" data-check-group="lvl-subjects" aria-label="Select {{ $s->name }}"></td>@endif
<td class="muted">{{ $loop->iteration }}</td><td><strong>{{ $s->name }}</strong> <span class="pill">{{ $s->short_name }}</span></td>
<td>@if($s->category === 'Core')<span class="pill pill-open">Core</span>@else<span class="pill">{{ $s->category ?? '-' }}</span>@endif</td>
<td>@if($s->active)<span class="pill pill-open">Active</span>@else<span class="pill pill-closed">Inactive</span>@endif</td>
<td>{{ $usage[$s->subject] ? implode(', ', $usage[$s->subject]) : 'None' }}</td>
@if($manage)<td><div class="row-actions"><form method="post" action="/class-subjects" class="inline">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="level" value="{{ $level->id }}"><input type="hidden" name="subjects[]" value="{{ $s->subject }}">
<x-button size="sm" variant="secondary" name="action" value="{{ $s->active ? 'deactivate' : 'activate' }}">{{ $s->active ? 'Deactivate' : 'Activate' }}</x-button>
@unless($usage[$s->subject])<x-button size="sm" variant="danger" name="action" value="delete" data-confirm="Delete only {{ $s->name }} from {{ $level->name }}?">Delete</x-button>@endunless</form></div></td>@endif
</tr>@endforeach
</tbody></table></div>@endif
</x-card>

<x-card title="Arms and teachers{{ $session ? ' · Session '.$session->name : '' }}">
@if($arms->isEmpty())<x-empty icon="presentation" title="No {{ $level->name }} arms this session">Arms (for example {{ $level->name }}A) are created on the school profile. They inherit the subjects above.</x-empty>
@else
<div class="cs-grid">
@foreach($arms as $a)
@php $taught = $a->rows->whereNotNull('teacher_id')->count(); @endphp
<article class="cs-class">
<header><div><h4>{{ $a->name }}</h4><span class="muted">{{ $a->rows->count() }} subjects inherited</span></div><span class="pill pill-{{ $taught >= $a->rows->count() && $taught ? 'open' : 'planned' }}">{{ $taught }}/{{ $a->rows->count() }} teachers</span></header>
<ul class="cs-teachers">@foreach($a->rows as $row)<li><span>{{ $row->name }}</span>@if($row->teacher_id)<strong>{{ $row->teacher }}</strong>@else<em>No teacher yet</em>@endif</li>@endforeach</ul>
@if($manage)<footer><x-button size="sm" icon="user-check" href="/class-subjects/{{ $a->id }}/assign">Set teachers</x-button></footer>@endif
</article>
@endforeach
</div>
@endif
</x-card>
@endsection
