@extends('layout')
@section('title', $title)
@section('body')
<div class="cs-head">
<div><h1>Class subjects</h1><p class="muted">Which subjects each class offers this session, and who teaches them.</p></div>
<div class="cs-head-actions">
@if($schools->count() > 1)<form method="get" class="cs-picker"><label for="school">School</label><select id="school" name="school" data-searchable data-autosubmit>
<option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select>
<noscript><x-button size="sm" variant="secondary">Show</x-button></noscript></form>@endif
@if($manage || $office)<x-button icon="plus" variant="success" :href="'/class-subjects/bulk'.($manage ? '?school='.$school->id : '')">Assign subjects</x-button>@endif
</div>
</div>

@if(! $school)
<x-card><x-empty icon="school" title="Choose a school">Pick a school above to see the subjects assigned to its classes.</x-empty></x-card>
@else
<div class="cs-banner">
<span class="cs-avatar" aria-hidden="true">{{ App\Ui::initials($school->name) }}</span>
<div class="cs-banner-text"><h2>{{ $school->name }}</h2><span>{{ $school->lgea }} LGEA · Subjects are set per class and kept across sessions</span></div>
@if($manage)<span class="pill pill-open"><x-icon name="check"/> You can assign subjects</span>@else<span class="pill"><x-icon name="eye"/> View only</span>@endif
</div>
@unless($manage)<x-alert type="info">{{ $office ? 'You can add subjects to many classes at once with Assign subjects; the school then adds the teachers.' : 'Subjects are assigned by the school.' }} To change a class or its teachers for a school, impersonate one of its users in act mode; the change is recorded as made on their behalf.</x-alert>@endunless

@php $arms = $levels->flatMap(fn ($l) => collect($l->arms)->map(fn ($a) => (object) ['taught' => $a->taught, 'need' => $l->active])); @endphp
<div class="stats">
<x-stat label="Classes" :value="$levels->count()" icon="presentation" color="blue" :sub="$arms->count().' arms'.($session ? ' in '.$session->name : '')"/>
<x-stat label="With subjects" :value="$levels->where('active', '>', 0)->count()" icon="book-open" color="green" :sub="$levels->where('active', 0)->count().' without'"/>
<x-stat label="Subjects assigned" :value="$levels->sum('active')" icon="list-checks" color="purple"/>
<x-stat label="Arms fully staffed" :value="$arms->filter(fn ($a) => $a->need > 0 && $a->taught >= $a->need)->count()" icon="user-check" color="orange" sub="every subject has a teacher"/>
</div>

@if($levels->isEmpty())
<x-card><x-empty icon="presentation" title="No classes">The school type offers no class levels yet.</x-empty></x-card>
@else
@foreach($levels->groupBy('education') as $education => $list)
<section class="cs-level">
<h3 class="cs-level-title">{{ $education }} <span class="pill">{{ $list->count() }} {{ Str::plural('class', $list->count()) }}</span></h3>
<div class="cs-grid">
@foreach($list as $l)
<article class="cs-class {{ $l->active ? '' : 'is-empty' }}">
<header><div><h4>{{ $l->name }}</h4><span class="muted">{{ $l->active }} {{ Str::plural('subject', $l->active) }}@if($l->inactive) · {{ $l->inactive }} inactive @endif</span></div>
@if($l->active)<span class="pill pill-open">{{ $l->active }} subjects</span>@else<span class="pill pill-closed">No subjects</span>@endif</header>
@if($l->active)
<div class="cs-chips">@foreach(array_slice($l->names, 0, 6) as $n)<span class="cs-chip">{{ $n }}</span>@endforeach @if(count($l->names) > 6)<span class="cs-chip more">+{{ count($l->names) - 6 }} more</span>@endif</div>
@else
<p class="cs-none"><x-icon name="book-open"/> No subjects yet.@if($manage || $office) Use Assign subjects to add them.@endif</p>
@endif
@if($l->arms)
<div class="cs-arms">@foreach($l->arms as $a)<span class="cs-arm" title="Teachers assigned in {{ $a->name }}"><strong>{{ $a->name }}</strong> {{ $a->taught }}/{{ $l->active }} teachers</span>@endforeach</div>
@elseif($session)<p class="cs-none muted">No arms in {{ $session->name }} yet.</p>@endif
<footer><x-button size="sm" variant="secondary" icon="eye" href="/class-subjects/level/{{ $l->id }}?school={{ $school->id }}">View</x-button>@if($manage)<x-button size="sm" :icon="$l->active ? 'pencil' : 'plus'" :href="'/class-subjects/bulk?school='.$school->id.'&level[]='.$l->id">{{ $l->active ? 'Add subjects' : 'Assign' }}</x-button>@endif</footer>
</article>
@endforeach
</div>
</section>
@endforeach
@endif
@endif
@endsection
