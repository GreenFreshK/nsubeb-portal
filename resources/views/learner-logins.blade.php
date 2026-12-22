@extends('layout')
@section('title', 'Learner logins')
@section('body')
@php $class = $query['class'] ?? ''; @endphp
<x-page-header title="Learner logins" subtitle="Every learner signs in with a user ID, which never changes, and a password.">
@if($school && $rows->total())<a class="btn" href="/learners/logins/cards?{{ http_build_query(['school' => $school->id] + array_filter(['class' => $class])) }}"><x-icon name="printer"/>Print login cards</a>@endif
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif

@if($decide)<section class="card ll-rule"><div><h2>Who may change learner passwords?</h2><p class="muted">{{ $open ? 'Headquarters, LGEA offices and schools, each for their own learners.' : 'Only headquarters. Schools can see and print them but not change them.' }}</p></div>
<form method="post" action="/learners/logins">@csrf<input type="hidden" name="action" value="policy"><input type="hidden" name="open" value="{{ $open ? 0 : 1 }}"><button class="btn {{ $open ? 'btn-secondary' : 'btn-success' }}">{{ $open ? 'Keep for headquarters only' : 'Let schools change them too' }}</button></form></section>@endif

<x-card><form method="get" class="ll-filter">
@if($schools->count() > 1)<label>School<select name="school" data-searchable data-autosubmit><option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>@endif
@if($school)<label>Class<select name="class" data-plain data-autosubmit><option value="">All classes</option>@foreach($classes as $c)<option value="{{ $c->id ?? 'none' }}" @selected($class === (string) ($c->id ?? 'none'))>{{ $c->name ?? 'Not in a class' }} ({{ $c->n }})</option>@endforeach</select></label>
<label>Search<input name="q" value="{{ $query['q'] ?? '' }}" maxlength="80" placeholder="Name or user ID"></label>@endif
<button class="btn btn-secondary"><x-icon name="search"/>Show</button></form></x-card>

@if(! $school)
<x-card><x-empty icon="school" title="Choose a school">Pick a school above to see its learners' logins.</x-empty></x-card>
@elseif(! $rows->total())
<x-card><x-empty icon="graduation-cap" title="No learners found">Admit learners first, or choose another class.</x-empty></x-card>
@else
<x-card>
<div class="table-wrap plain"><table><thead><tr><th>#</th><th>Learner</th><th>Class</th><th>User ID</th><th>Password</th>@if($change)<th class="right">Change</th>@endif</tr></thead><tbody>
@foreach($rows as $p)<tr><td class="num">{{ $rows->firstItem() + $loop->index }}</td><td><strong>{{ $p->surname }}, {{ $p->first_name }} {{ $p->middle_name }}</strong></td><td>{{ $p->class ?? 'Not in a class' }}</td><td><span class="id-chip">{{ $p->username }}</span></td>
<td><details class="ll-secret"><summary>Show</summary><code>{{ App\LearnerLogin::reveal($p->secret) ?: 'Make a new one' }}</code></details></td>
@if($change)<td class="right"><button type="button" class="btn btn-secondary btn-sm" data-open="pw-{{ $p->id }}"><x-icon name="key-round"/>New password</button></td>@endif</tr>@endforeach
</tbody></table></div>
<div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }}</span><x-pagination :rows="$rows"/></div>
@if($change && ctype_digit($class))<form method="post" action="/learners/logins" class="ll-class">@csrf<input type="hidden" name="action" value="class"><input type="hidden" name="class" value="{{ $class }}"><button class="btn btn-danger-outline" data-confirm="Make new passwords for every learner in this class? Their old passwords stop working."><x-icon name="rotate-ccw"/>New passwords for the whole class</button></form>@endif
</x-card>
@if($change)@foreach($rows as $p)<x-modal :id="'pw-'.$p->id" :title="'New password for '.$p->first_name.' '.$p->surname"><form method="post" action="/learners/logins">@csrf<input type="hidden" name="action" value="change"><input type="hidden" name="person" value="{{ $p->id }}">
<label>Password <small class="muted">(leave empty and the portal makes one)</small><input name="password" minlength="6" maxlength="30" autocomplete="off"></label><p class="muted">The old password stops working at once.</p>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save password</x-button></div></form></x-modal>@endforeach @endif
@endif
@endsection
