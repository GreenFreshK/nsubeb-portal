@extends('layout')
@php $learner = $kind === 'learner'; $noun = $learner ? 'learner' : 'staff member'; $base = $learner ? 'learners' : 'staff'; @endphp
@section('title', $learner ? 'Learners' : 'Staff')
@section('body')
<x-page-header :title="$learner ? 'Learner directory' : 'Staff directory'" :subtitle="$unit ? $schools->firstWhere('id', $unit)?->name : 'All schools in your jurisdiction'">
  @if($canExport)<x-export-buttons :query="$query"/>@endif
  @if($canAdmit)
  @php
    $at = $unit ? ($learner ? "?unit=$unit" : "?school=$unit") : '';
    $ways = $learner ? [["/registry/learner$at#register", 'user-plus', 'Single admission', 'Register one learner'], ['/learners/bulk'.($unit ? "?school=$unit" : ''), 'users', 'Bulk admission', 'Type, upload Excel or scan a paper list']]
      : [["/staff/bulk$at", 'user-plus', 'Bulk onboarding', 'One person or a whole list: type, upload Excel or scan'], ["/staff/logins$at", 'key-round', 'Staff logins', 'User IDs, passwords and login cards'], ["/staff/transfers$at", 'arrow-right', 'Staff transfers', 'Move staff to another school']];
  @endphp
  <x-split-button :label="$learner ? 'Admit learner' : 'Add staff'" icon="user-plus" :href="$ways[0][0]" :items="$ways"/>
  @endif
</x-page-header>
<section class="tiles" aria-label="{{ ucfirst($noun) }} figures">
  <x-tile label="Total" :value="$tiles['total']" color="purple"/>
  <x-tile label="Active" :value="$tiles['active']" color="green"/>
  <x-tile label="Inactive" :value="$tiles['inactive']" color="orange"/>
  <x-tile label="Male" :value="$tiles['male']" color="blue"/>
  <x-tile label="Female" :value="$tiles['female']" color="pink"/>
</section>
<x-card class="filter-card">
  <p class="filter-title"><x-icon name="funnel"/>Filter {{ $learner ? 'learners' : 'staff' }}</p>
  <form method="get" role="search">
    <div class="filter-row">
      @if($schools->count() > 1)<label>School<select name="unit"><option value="">All schools</option>@foreach($schools as $s)<option value="{{ $s->id }}" @selected($unit === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></label>
      @elseif($unit)<input type="hidden" name="unit" value="{{ $unit }}">@endif
      @if($learner)
      <label>Session<select name="session_id"><option value="">All sessions</option>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected((int) ($query['session_id'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></label>
      <label>Class<select name="class_id" @disabled(! $unit)><option value="">{{ $unit ? 'All classes' : 'Choose a school first' }}</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected((int) ($query['class_id'] ?? 0) === (int) $c->id)>{{ $c->name }}</option>@endforeach</select></label>
      @else
      <label>Work<select name="work"><option value="">All</option><option value="teaching" @selected(($query['work'] ?? '') === 'teaching')>Teaching</option><option value="non-teaching" @selected(($query['work'] ?? '') === 'non-teaching')>Non-teaching</option></select></label>
      <label>Record<select name="record"><option value="">All</option><option value="missing" @selected(($query['record'] ?? '') === 'missing')>Not complete</option><option value="complete" @selected(($query['record'] ?? '') === 'complete')>Complete, not checked</option><option value="checked" @selected(($query['record'] ?? '') === 'checked')>Checked</option></select></label>
      @endif
      <label>Status<select name="status"><option value="">All statuses</option><option value="active" @selected(($query['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($query['status'] ?? '') === 'inactive')>Inactive</option></select></label>
      <label>Search<span class="input-prefix"><span><x-icon name="search"/></span><input name="q" value="{{ $query['q'] ?? '' }}" placeholder="Name or ID" maxlength="120"></span></label>
    </div>
    <div class="filter-actions"><a class="btn btn-clear" href="/{{ $base }}"><x-icon name="rotate-ccw"/>Clear</a><button><x-icon name="funnel"/>Apply filters</button></div>
  </form>
</x-card>
<x-card>
  @if($rows->total() === 0)
  <x-empty :icon="$learner ? 'graduation-cap' : 'users'" :title="'No '.($learner ? 'learners' : 'staff').' match these filters'">Clear the filters, or admit a new {{ $noun }}.</x-empty>
  @else
  <div class="table-wrap plain"><table class="dir-people">
  <thead><tr><th>#</th><th>Photo</th><th>Name</th><th>{{ $learner ? 'Class' : 'Designation' }}</th><th>User ID</th><th>Gender</th>@unless($learner)<th>Record</th>@endunless @if($schools->count() > 1 && ! $unit)<th>School</th>@endif<th>Status</th><th class="right">Actions</th></tr></thead>
  <tbody>
  @foreach($rows as $p)
  @php $n = ($rows->currentPage() - 1) * $rows->perPage() + $loop->iteration; $modes = $p['_user'] ? ($enter[$p['_user']] ?? []) : []; $dialog = 'enter-p'.$p['_id']; $page = ! $learner && isset($opens[$p['_unit']]) ? '/staff/'.$p['_id'] : "/registry/$kind/".$p['_id']; @endphp
  <tr>
  <td class="num">#{{ str_pad($n, 2, '0', STR_PAD_LEFT) }}</td>
  <td><span class="avatar avatar-sm avatar-round" aria-hidden="true">{{ $p['_initials'] }}</span></td>
  <td><strong>{{ $p['name'] }}</strong>@if($p['_sample'] ?? false) <span class="sample-badge">Sample data</span>@endif</td>
  <td>{{ $learner ? $p['class'] : $p['designation'] }}@unless($learner)<br><small>{{ $p['work'] }}</small>@endunless</td>
  <td><span class="id-chip">{{ $p['number'] }}</span>@if($p['_admission'] ?? null)<br><small class="muted">Admission no. {{ $p['_admission'] }}</small>@endif @if($p['_official'] ?? null)<br><small class="muted">File no. {{ $p['_official'] }}</small>@endif</td>
  <td><span class="gender gender-{{ in_array($p['_gender'], ['male', 'female'], true) ? $p['_gender'] : 'other' }}">{{ $p['gender'] }}</span></td>
  @unless($learner)<td>@if($p['_checked'])<span class="pill pill-open"><x-icon name="circle-check"/>Checked</span>@else<span class="pill">{{ $p['_complete'] }}%</span>@endif</td>@endunless
  @if($schools->count() > 1 && ! $unit)<td>{{ $p['school'] }}</td>@endif
  <td><x-status :active="$p['_active']" :label="$p['status']"/></td>
  <td><div class="actions">
    <a class="act act-blue" href="{{ $page }}" aria-label="View {{ $p['name'] }}" title="View record"><x-icon name="eye"/></a>
    <a class="act act-lilac" href="{{ $page.(str_starts_with($page, '/registry') ? '#edit' : '') }}" aria-label="Edit {{ $p['name'] }}" title="Edit"><x-icon name="pencil"/></a>
    @if($canCard)<a class="act act-purple" href="/cards?unit={{ $p['_unit'] }}" aria-label="Identity card for {{ $p['name'] }}" title="Identity card"><x-icon name="id-card"/></a>@endif
    @if($modes)<button type="button" class="act act-green" data-open="{{ $dialog }}" aria-label="Enter as {{ $p['name'] }}" title="Enter account"><x-icon name="door-open"/></button>@endif
  </div>
  @if($modes)<x-enter-modal :id="$dialog" :title="'Enter '.$p['name'].'\'s account'" :candidates="collect([(object) ['id' => $p['_user'], 'name' => $p['name'], 'roles' => ucfirst($noun), 'modes' => $modes]])" :default-mode="$defaultMode" :return-to="request()->getRequestUri()"/>@endif
  </td></tr>
  @endforeach
  </tbody></table></div>
  <div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }} &middot; Generated {{ $result->stamp() }} &middot; <span class="fingerprint">Fingerprint {{ $result->fingerprint }}</span></span><x-pagination :rows="$rows"/></div>
  @endif
</x-card>
@endsection
