@extends('layout')
@section('title', 'Promotion')
@section('body')
@php $was = old('action'); $hold = array_map('intval', (array) old('people', [])); $base = $school ? '/promotions?school='.$school->id : '/promotions'; @endphp
<x-page-header title="Promotion" :subtitle="$class ? $school->name.' · '.$class->name.', '.$class->session_name : 'Move learners to the next session. Every learner is promoted, repeating or dropped out.'">
@if($class)<x-button :href="$base" variant="secondary" icon="arrow-left">All classes</x-button>@endif
@if(! $class && App\Ops::root('references.manage'))<x-button href="/promotion-reasons" variant="secondary" icon="list-checks">Reasons</x-button>@endif
@if($school)<x-button :href="'/enrolment?school='.$school->id" variant="secondary" icon="chart-column">Enrolment figures</x-button>@endif
</x-page-header>
@if($errors->any() && ! $was)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif

@if($pending->isNotEmpty() && ! $class)
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="trending-up"/></span><div><h2>Double promotions to decide ({{ $pending->count() }})</h2><p class="muted">Schools ask for these learners to skip a class.</p></div></div>
<div class="en-table"><table><thead><tr><th>Learner</th><th>School</th><th>From</th><th>To</th><th>Why</th><th class="right">Decision</th></tr></thead><tbody>
@foreach($pending as $m)<tr><td><strong>{{ $m->surname }}, {{ $m->first_name }}</strong><br><small class="muted">{{ $m->identifier }}</small></td><td>{{ $m->school }}</td><td>{{ $m->from }}</td><td>{{ $m->to }}</td><td>{{ $m->note }}<br><small class="muted">{{ $m->officer }}</small></td>
<td><form method="post" action="/promotions" class="row-actions">@csrf<input type="hidden" name="id" value="{{ $m->id }}"><button class="btn btn-success btn-sm" name="action" value="approve"><x-icon name="check"/>Approve</button><button class="btn btn-danger-outline btn-sm" name="action" value="refuse"><x-icon name="x"/>Refuse</button></form></td></tr>@endforeach
</tbody></table></div></section>@endif

@if($schools->count() > 1 && ! $class)<x-card><form method="get" class="ll-filter"><label>School<select name="school" data-searchable data-autosubmit><option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label><button class="btn btn-secondary">Show</button></form></x-card>@endif

@if(! $school)
<x-card><x-empty icon="school" title="Choose a school">Pick a school above to see its classes.</x-empty></x-card>
@elseif(! $class)
@if($classes->isEmpty())<x-card><x-empty icon="presentation" title="No learners in a class">Admit learners into a class first.</x-empty></x-card>@endif
@foreach($classes->groupBy('session_name') as $name => $list)
<section class="cs-level"><h3 class="cs-level-title">{{ $name }} @if($to = $list[0]->next)<x-icon name="arrow-right"/> {{ $to->name }}@endif @if($open = $to ? $list->sum('open') : 0)<span class="pill pill-planned">{{ $open }} still to decide</span>@endif</h3>
@unless($to)<p class="muted">The session after {{ $name }} is not set up yet, so nobody can be promoted from it. Headquarters adds it under Sessions &amp; terms. You can already record a learner who dropped out, or move one to another arm.</p>@endunless
<div class="cs-grid">@foreach($list as $c)
<article class="cs-class {{ $to && ! $c->open ? '' : 'is-empty' }}"><header><div><h4>{{ $c->name }}</h4><span class="muted">{{ $c->total }} {{ Str::plural('learner', $c->total) }}</span></div>@if($to && ! $c->open)<span class="pill pill-open"><x-icon name="check"/> Complete</span>@endif</header>
@if($to)<div class="cs-progress"><progress max="{{ $c->total }}" value="{{ $c->decided }}" aria-label="Decided"></progress><strong>{{ $c->decided }}/{{ $c->total }}</strong></div>@endif
<footer><a class="btn btn-sm {{ $to && $c->open ? '' : 'btn-secondary' }}" href="{{ $base }}&class={{ $c->id }}">{{ $to && $c->open ? 'Promote learners' : 'Open' }}</a></footer></article>@endforeach</div></section>
@endforeach

<section class="card" id="incoming"><div class="ba-title"><span class="ba-badge"><x-icon name="user-plus"/></span><div><h2>Take in learners from another school</h2><p class="muted">For learners who finished another school, or who left and come back. They keep their user ID and password.</p></div></div>
@if($was === 'accept' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="/promotions">@csrf<input type="hidden" name="action" value="accept"><input type="hidden" name="school" value="{{ $school->id }}">
@if($incoming->isNotEmpty())<div class="en-table"><table><thead><tr><th><input type="checkbox" data-check-all="incoming" aria-label="Select all"></th><th>Learner</th><th>Coming from</th><th>Class finished</th></tr></thead><tbody>
@foreach($incoming as $p)<tr><td><input type="checkbox" name="people[]" value="{{ $p->id }}" data-check-group="incoming" @checked($was === 'accept' && in_array((int) $p->id, $hold, true)) aria-label="{{ $p->first_name }} {{ $p->surname }}"></td><td><strong>{{ $p->surname }}, {{ $p->first_name }}</strong><br><small class="muted">{{ $p->identifier }}</small></td><td>{{ $p->school }}</td><td>{{ $p->level }}</td></tr>@endforeach</tbody></table></div>@endif
<div class="ll-filter"><label>{{ $incoming->isNotEmpty() ? 'Or a user ID' : 'User ID' }}<input name="identifier" maxlength="40" value="{{ old('identifier') }}" placeholder="e.g. STU/2026/LAF-LEP/00001"></label>
<label>Class<select name="to_level" id="in-level" data-plain>@foreach($levels as $l)<option value="{{ $l->id }}" @selected((int) old('to_level') === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></label>
@if($arms->isNotEmpty())<label>Arm, if the class has arms<select name="to_arm" data-plain data-filter-by="in-level"><option value="">No arm</option>@foreach($levels as $l)@foreach($arms[$l->id] ?? [] as $a)<option value="{{ $a->id }}" data-parent="{{ $l->id }}" @selected((int) old('to_arm') === (int) $a->id)>{{ App\ClassArms::name($l->name, $a->arm) }}</option>@endforeach @endforeach</select></label>@endif
<button class="btn"><x-icon name="check"/>Take in</button></div></form></section>
@else

@php
$to = $class->next;
$mine = fn ($level) => $arms[$level] ?? collect();
$same = optional($mine($class->level)->firstWhere('id', $class->arm))->arm;
$pick = fn ($o, $list) => (int) (old("arm.$o") ?: optional($list->firstWhere('arm', $same))->id ?: ($list->count() === 1 ? $list[0]->id : 0));
$other = $class->running ? $mine($class->level)->where('id', '!=', $class->arm)->values() : collect();
@endphp
@if(! $to)<x-alert type="info">The session after {{ $class->session_name }} is not set up yet, so nobody can be promoted. Headquarters adds it under Sessions &amp; terms.</x-alert>
@elseif(! $begun)<x-alert type="info">{{ $to->name }} has not begun{{ $to->starts ? ' (it begins on '.date('j F Y', strtotime($to->starts)).')' : '' }}. You can decide now. Learners stay in {{ $class->name }} until then, and are moved when it begins.</x-alert>@endif

@if($open->isNotEmpty())
<form method="post" action="/promotions" id="promote">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="class" value="{{ $class->id }}">
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="users"/></span><div><h2>{{ $open->count() }} {{ Str::plural('learner', $open->count()) }} to decide</h2><p class="muted">Tick learners, then choose what happens to them. Deal first with those who repeat or left, then select all and promote.</p></div>
<label class="input-prefix pm-search"><span><x-icon name="search"/></span><input type="search" data-table-search="pm-table" placeholder="Find a learner" aria-label="Find a learner"></label></div>
<div class="en-table"><table id="pm-table"><thead><tr><th><input type="checkbox" data-check-all="learners" aria-label="Select all"></th><th>#</th><th>Learner</th><th>User ID</th><th>Gender</th><th class="n">Age</th><th><span class="sr-only">Notes</span></th></tr></thead><tbody>
@foreach($open as $p)<tr><td><input type="checkbox" name="people[]" value="{{ $p->id }}" data-check-group="learners" @checked(in_array((int) $p->id, $hold, true)) aria-label="{{ $p->first_name }} {{ $p->surname }}"></td><td class="num">{{ $loop->iteration }}</td>
<td><div class="entity"><span class="avatar avatar-sm avatar-round" aria-hidden="true">{{ App\Ui::initials($p->first_name.' '.$p->surname) }}</span><strong>{{ $p->surname }}, {{ $p->first_name }} {{ $p->middle_name }}</strong></div></td><td><span class="id-chip">{{ $p->identifier }}</span></td>
<td><span class="gender gender-{{ str_replace('gender-', '', $p->gender_code) }}">{{ $p->gender }}</span></td><td class="n">{{ $p->birth ? Carbon\Carbon::parse($p->birth)->age : '–' }}</td><td>@if(isset($refused[$p->id]))<span class="pill pill-planned">Double promotion refused</span>@endif</td></tr>@endforeach
</tbody></table></div></section>
<div class="pm-bar" data-check-bar="learners" hidden><strong><span data-check-count="learners">0</span> selected</strong>
@if($to && $next)<button type="button" class="btn" data-open="pm-promoted"><x-icon name="{{ $ends ? 'graduation-cap' : 'trending-up' }}"/>{{ $ends ? 'Graduate and move to' : 'Promote to' }} {{ $next->name }}</button>@endif
@if($to && (! $next || $ends))<button type="button" class="btn {{ $next ? 'btn-secondary' : '' }}" data-open="pm-completed"><x-icon name="graduation-cap"/>{{ $next ? 'Graduate and leave' : 'Graduated' }}</button>@endif
@if($to)<button type="button" class="btn btn-warning" data-open="pm-repeated"><x-icon name="rotate-ccw"/>Repeating</button>@endif
<button type="button" class="btn btn-danger" data-open="pm-dropout"><x-icon name="user-x"/>Dropped out</button>
@if($to && $higher->isNotEmpty())<button type="button" class="btn btn-secondary" data-open="pm-double"><x-icon name="sparkles"/>Double promotion</button>@endif
@if($other->isNotEmpty())<button type="button" class="btn btn-secondary" data-open="pm-arm"><x-icon name="layers"/>Other arm</button>@endif</div>

@php $head = fn ($text) => '<div class="pm-from"><span>From</span><strong>'.e($class->name).'</strong><span>'.e($class->session_name).'</span></div><div class="pm-from pm-to"><span>To</span><strong>'.e($text).'</strong><span>'.e($to->name ?? '').'</span></div>'; @endphp
@if($to && $next)<x-modal id="pm-promoted" :title="$ends ? 'Graduate learners' : 'Promote learners'" :data-auto-open="$was === 'promoted'">
@if($was === 'promoted' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected.@if($ends) They graduate from {{ $ends->name }} and go on to {{ $next->name }} in this school.{{ $paper ? ' Each gets a certificate.' : '' }}@endif</p><div class="pm-move">{!! $head($next->name) !!}</div>
@if($mine($next->id)->isNotEmpty())@php $list = $mine($next->id)->values(); @endphp<label>Arm<select name="arm[promoted]" data-plain><option value="">Choose arm</option>@foreach($list as $a)<option value="{{ $a->id }}" @selected($pick('promoted', $list) === (int) $a->id)>{{ App\ClassArms::name($next->name, $a->arm) }}</option>@endforeach</select></label>@endif
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-success" name="action" value="promoted"><x-icon name="check"/>{{ $ends ? 'Graduate' : 'Promote' }}</button></div></x-modal>@endif
@if($to && (! $next || $ends))<x-modal id="pm-completed" title="Graduate learners" :data-auto-open="$was === 'completed'">
@if($was === 'completed' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected. {{ $after ? 'They graduate here and go on to '.$after->name.' in another school.' : 'They have finished '.$class->name.', so their basic education is complete.' }}{{ $paper ? ' Each gets a certificate with a code anybody can check.' : '' }}</p>
@if($after)<label>Next school <small class="muted">(if you know it)</small><select name="next_school" data-searchable><option value="">Not known</option>@foreach($nextSchools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected((int) old('next_school') === (int) $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label><p class="muted">That school takes them in on its own Promotion page. They keep their user ID, and can still sign in to see their report cards and certificate.</p>@endif
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-success" name="action" value="completed"><x-icon name="graduation-cap"/>Graduate</button></div></x-modal>@endif
@if($to)<x-modal id="pm-repeated" class="modal-wide" title="Repeating the class" :data-auto-open="$was === 'repeated'">
@if($was === 'repeated' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected.</p><div class="pm-move">{!! $head($level->name ?? $class->name) !!}</div>
@if($mine($class->level)->isNotEmpty())@php $list = $mine($class->level)->values(); @endphp<label>Arm<select name="arm[repeated]" data-plain><option value="">Choose arm</option>@foreach($list as $a)<option value="{{ $a->id }}" @selected($pick('repeated', $list) === (int) $a->id)>{{ App\ClassArms::name($level->name, $a->arm) }}</option>@endforeach</select></label>@endif
<p><strong>Why are they repeating?</strong> <span class="muted">(optional)</span></p>
@include('promotion-why', ['outcome' => 'repeated', 'list' => $reasons['repeated'], 'must' => false, 'empty' => 'No reason given'])
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-warning" name="action" value="repeated"><x-icon name="check"/>Save as repeating</button></div></x-modal>@endif
<x-modal id="pm-dropout" class="modal-wide" title="Why did they drop out?" :data-auto-open="$was === 'dropout'">
@if($was === 'dropout' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected. Choose a reason for each learner. They leave the class today and can no longer sign in, and can be taken in again later.</p>
@include('promotion-why', ['outcome' => 'dropout', 'list' => $reasons['dropout'], 'must' => true, 'empty' => 'Choose the reason'])
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-danger" name="action" value="dropout"><x-icon name="check"/>Save as dropped out</button></div></x-modal>
@if($to && $higher->isNotEmpty())<x-modal id="pm-double" title="Double promotion" :data-auto-open="$was === 'double'">
@if($was === 'double' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected. {{ App\Ops::root('promotion.approve') ? 'You decide this for headquarters, so it takes effect without another approval.' : 'Headquarters has to approve this. Until then the learner stays where they are.' }}</p>
<label>Class<select name="level" id="pm-level" data-plain>@foreach($higher as $l)<option value="{{ $l->id }}" @selected((int) old('level') === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></label>
@if($higher->contains(fn ($l) => $mine($l->id)->isNotEmpty()))<label>Arm, if the class has arms<select name="arm[double]" data-plain data-filter-by="pm-level"><option value="">No arm</option>@foreach($higher as $l)@foreach($mine($l->id) as $a)<option value="{{ $a->id }}" data-parent="{{ $l->id }}" @selected((int) old('arm.double') === (int) $a->id)>{{ App\ClassArms::name($l->name, $a->arm) }}</option>@endforeach @endforeach</select></label>@endif
<label>Why should the learner skip a class?<input name="note[double]" maxlength="300" value="{{ old('note.double') }}"></label>
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn btn-success" name="action" value="double"><x-icon name="check"/>{{ App\Ops::root('promotion.approve') ? 'Promote' : 'Send to headquarters' }}</button></div></x-modal>@endif
@if($other->isNotEmpty())<x-modal id="pm-arm" title="Move to another arm" :data-auto-open="$was === 'arm'">
@if($was === 'arm' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<p><strong data-check-count="learners">0</strong> selected. They stay in the same class and session.</p>
<label>Arm<select name="arm[arm]" data-plain>@foreach($other as $a)<option value="{{ $a->id }}">{{ App\ClassArms::name($level->name, $a->arm) }}</option>@endforeach</select></label>
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn" name="action" value="arm"><x-icon name="check"/>Move</button></div></x-modal>@endif
</form>
@elseif($to)<section class="ba-done"><span class="ba-done-icon"><x-icon name="circle-check" size="lg"/></span><div><h2>Every learner of {{ $class->name }} has a decision</h2><p>You can still take one back below.</p></div><a class="btn btn-secondary" href="{{ $base }}">Next class</a></section>@endif

@if($made->isNotEmpty())
<section class="card"><div class="ba-title"><span class="ba-badge"><x-icon name="list-checks"/></span><h2>Decided ({{ $made->count() }})</h2>@if($ends && $paper)<x-button :href="'/graduates?school='.$school->id.'&level='.$class->level.'&session='.$class->session" variant="secondary" icon="graduation-cap">Certificates</x-button>@endif</div>
@if($was === 'undo' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<div class="en-table"><table><thead><tr><th>Learner</th><th>Decision</th><th>Details</th><th class="right"><span class="sr-only">Undo</span></th></tr></thead><tbody>
@foreach($made as $m)<tr><td><strong>{{ $m->surname }}, {{ $m->first_name }}</strong><br><small class="muted">{{ $m->identifier }}</small></td><td><span class="pm-tag pm-{{ $m->outcome }}">{{ $ends && $m->outcome === 'promoted' ? 'Graduated' : App\Promotion::OUTCOMES[$m->outcome] }}</span></td>
<td>{{ $m->level ? App\ClassArms::name($m->level, $m->arm) : ($m->reason ?? $m->school ?? '') }}@if($m->level && $m->reason)<br><small class="muted">{{ $m->reason }}</small>@endif @if($m->note)<br><small class="muted">{{ $m->note }}</small>@endif @if($m->state === 'pending')<br><small class="muted">Waiting for headquarters</small>@elseif($m->state === 'waiting')<br><small class="muted">Moves when {{ $to->name ?? 'the next session' }} begins</small>@endif</td>
<td class="right">@unless($m->accepted_at)<form method="post" action="/promotions">@csrf<input type="hidden" name="action" value="undo"><input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="class" value="{{ $class->id }}"><input type="hidden" name="id" value="{{ $m->id }}"><button class="btn btn-secondary btn-sm" data-confirm="Take back the decision for {{ $m->first_name }} {{ $m->surname }}?"><x-icon name="undo-2"/>Undo</button></form>@endunless</td></tr>@endforeach
</tbody></table></div></section>@endif
@endif
@endsection
