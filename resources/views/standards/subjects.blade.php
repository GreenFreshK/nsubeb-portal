@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
<x-alert type="info">Only NSUBEB headquarters creates subjects. Schools choose from this list for their classes; they can never add their own.</x-alert>
@php $byCat = $subjects->groupBy('parent_id'); @endphp
<div class="stats">
<x-stat label="Subjects" :value="$subjects->where('active', 1)->count()" icon="book-open" color="blue"/>
@foreach($categories->where('active', 1) as $c)<x-stat :label="$c->name" :value="($byCat[$c->id] ?? collect())->where('active', 1)->count()" icon="{{ $loop->first ? 'circle-check' : 'list-checks' }}" color="{{ ['green', 'purple', 'orange', 'blue'][$loop->index % 4] }}"/>@endforeach
<x-stat label="Choice groups" :value="$groups->where('active', 1)->count()" icon="clipboard-list" color="orange"/>
</div>
<x-card title="Subject catalogue">
<x-slot:actions>
<x-modal-button variant="primary" size="" label="Add subject" title="Add a subject">@include('standards._subject', ['s' => null])</x-modal-button>
<x-modal-button variant="secondary" size="" label="Add many subjects" title="Add many subjects at once">
<form method="post">@csrf<input type="hidden" name="action" value="bulk">
<p class="muted">Paste or type one subject per line. To give a line its own classification, add it after a comma, for example <code>Agricultural Science, Optional</code>. Codes and short names are created for you; names already in the list are skipped.</p>
<label>Subjects, one per line<textarea name="lines" rows="12" required placeholder="English Studies&#10;Mathematics&#10;Basic Science and Technology&#10;Agricultural Science, Optional"></textarea></label>
<label>Classification for lines without one<select name="parent_id" required>@foreach($categories->where('active', 1) as $c)<option value="{{ $c->id }}" @selected($c->code === 'subject-category-optional')>{{ $c->name }}</option>@endforeach</select></label>
<button>Add subjects</button></form></x-modal-button>
</x-slot:actions>
@if($subjects->isEmpty())<x-empty icon="book" title="No subjects yet">Use Add subject, or Add many subjects to paste a list.</x-empty>@else
<div class="table-wrap"><table><thead><tr><th>#</th><th>Subject</th><th>Short name</th><th>Classification</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($subjects as $s)@php $cat = $categories->firstWhere('id', $s->parent_id); @endphp
<tr><td class="muted">{{ $loop->iteration }}</td><td><strong>{{ $s->name }}</strong></td><td><span class="pill">{{ $s->short_name }}</span></td>
<td>@if($cat)<span class="pill {{ $cat->position <= 1 ? 'pill-open' : 'pill-planned' }}">{{ $cat->name }}</span>@else<span class="muted">Not classified</span>@endif</td><td><x-status :active="(bool) $s->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $s->name }}">@include('standards._subject', ['s' => $s])</x-modal-button> @include('standards._delete', ['id' => $s->id, 'label' => $s->name])</div></td></tr>
@endforeach
</tbody></table></div>@endif
</x-card>

<x-card title="Subject classifications">
<x-slot:actions><x-modal-button variant="primary" size="" label="Add classification" title="Add a subject classification">@include('standards._category', ['c' => null])</x-modal-button></x-slot:actions>
<p class="muted">How a subject is offered, for example Core (every learner takes it) or Optional (the school or learner chooses).</p>
@if($categories->isEmpty())<x-empty icon="layers" title="No classifications yet"/>@else
<div class="table-wrap"><table><thead><tr><th>Classification</th><th>Subjects</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($categories as $c)<tr><td><strong>{{ $c->name }}</strong></td><td>{{ ($byCat[$c->id] ?? collect())->count() }}</td><td><x-status :active="(bool) $c->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $c->name }}">@include('standards._category', ['c' => $c])</x-modal-button> @include('standards._delete', ['id' => $c->id, 'label' => $c->name])</div></td></tr>@endforeach
</tbody></table></div>@endif
</x-card>

<x-card title="Choice groups">
<x-slot:actions><x-modal-button variant="primary" size="" label="Add choice group" title="Add a choice group">@include('standards._group', ['g' => null, 'c' => []])</x-modal-button></x-slot:actions>
<p class="muted">A learner takes the stated number of subjects from the group, for example one Nigerian language.</p>
@if($groups->isEmpty())<x-empty icon="book" title="No choice groups yet"/>@else
<div class="table-wrap"><table><thead><tr><th>Group</th><th>Rule</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($groups as $g)@php $c = json_decode($g->choices ?? '{}', true); @endphp
<tr><td><strong>{{ $g->name }}</strong></td><td>Choose {{ $c['choose'] ?? 1 }} of {{ $subjects->whereIn('code', $c['subjects'] ?? [])->pluck('name')->join(', ') }}</td><td><x-status :active="(bool) $g->active"/></td>
<td><div class="row-actions"><x-modal-button label="Edit" title="Edit {{ $g->name }}">@include('standards._group', ['g' => $g, 'c' => $c])</x-modal-button> @include('standards._delete', ['id' => $g->id, 'label' => $g->name])</div></td></tr>@endforeach
</tbody></table></div>@endif
</x-card>
@endsection
