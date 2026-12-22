@extends('layout')
@section('title', 'Management staff')
@section('body')
@php $sex = collect($here)->countBy('sex'); $add = '/office-staff/bulk'.($office ? '?school='.$office->id.(isset($f['department']) ? '&department='.$f['department'] : '') : ''); @endphp
<x-page-header title="Management staff" :subtitle="$office ? $office->name.', by department' : 'Staff of SUBEB headquarters and the LGEAs, by department. School staff are in the staff directory.'">
@if($canExport)<x-export-buttons :query="$f"/>@endif
@if($canAdd)<x-button :href="$add" icon="user-plus">Add management staff</x-button>@endif
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@include('office-staff.tabs', ['on' => 'people'])
<section class="tiles" aria-label="Management staff figures">
<x-tile label="Management staff" :value="count($here)" color="purple"/><x-tile label="Male" :value="$sex['gender-male'] ?? 0" color="blue"/><x-tile label="Female" :value="$sex['gender-female'] ?? 0" color="pink"/>
<x-tile :label="$office ? 'Departments with staff' : 'Offices with staff'" :value="$office ? $counts->keys()->filter()->count() : $all->count()" color="green"/><x-tile label="Records checked" :value="collect($here)->whereNotNull('checked_at')->count()" color="orange"/></section>

@if($offices->count() > 1)<x-card><div class="ba-title"><span class="ba-badge"><x-icon name="building-2"/></span><h2>Office</h2></div>
<nav class="os-offices" aria-label="Offices"><a href="/office-staff" @class(['on' => ! $office]) @if(! $office) aria-current="true" @endif><strong>All offices</strong><span>{{ number_format($all->sum()) }}</span></a>
@foreach($offices as $o)<a href="/office-staff?office={{ $o->id }}" @class(['on' => $office?->id === $o->id]) @if($office?->id === $o->id) aria-current="true" @endif><strong>{{ $o->kind === 'hq' ? 'SUBEB headquarters' : $o->name }}</strong><span>{{ number_format($all[$o->id] ?? 0) }}</span></a>@endforeach</nav></x-card>@endif

@if($office)<x-card><div class="ba-title"><span class="ba-badge"><x-icon name="layers"/></span><div><h2>Departments of {{ $office->name }}</h2><p class="muted">Choose one to see its staff.</p></div></div>
<div class="os-departments">@foreach($departments as $x)@php $c = $counts[$x->id] ?? null; $on = (int) ($f['department'] ?? 0) === (int) $x->id; @endphp
<a href="/office-staff?office={{ $office->id }}{{ $on ? '' : '&department='.$x->id }}" @class(['on' => $on, 'empty' => ! $c]) @if($on) aria-current="true" @endif><span class="os-n">{{ $c['total'] ?? 0 }}</span><span><strong>{{ $x->name }}</strong><small>{{ $c ? ($c['head'] === App\Reports\OfficeStaffReport::NO_HEAD ? 'Head not named yet' : $c['head']) : 'Nobody added yet' }}</small></span></a>@endforeach</div></x-card>@endif

<x-card class="filter-card"><form method="get" role="search" class="ll-filter">@foreach(['office', 'department'] as $k)@isset($f[$k])<input type="hidden" name="{{ $k }}" value="{{ $f[$k] }}">@endisset @endforeach
<label>Search<input name="q" value="{{ $f['q'] ?? '' }}" maxlength="80" placeholder="Name, designation or user ID"></label>
<label>Gender<select name="gender" data-plain data-autosubmit><option value="">All</option><option value="male" @selected(($f['gender'] ?? '') === 'male')>Male</option><option value="female" @selected(($f['gender'] ?? '') === 'female')>Female</option></select></label>
<label>Record<select name="record" data-plain data-autosubmit><option value="">All</option>@foreach(['missing' => 'Not complete', 'complete' => 'Complete, not checked', 'checked' => 'Checked'] as $k => $v)<option value="{{ $k }}" @selected(($f['record'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></label>
<button class="btn btn-secondary"><x-icon name="search"/>Show</button></form></x-card>

<x-card>
@if(! $rows->total())<x-empty icon="users" :title="array_diff_key($f, ['office' => 1]) ? 'Nobody here yet' : 'No management staff yet'">{{ $canAdd ? 'Add them one at a time or as a whole list, department by department.' : 'Nobody has been added yet.' }}</x-empty>
@else<div class="table-wrap plain"><table class="dir-people"><thead><tr><th>#</th><th>Photo</th><th>Name</th><th>Designation</th>@unless($office)<th>Office</th>@endunless<th>User ID</th><th>Gender</th><th>Record</th><th>Status</th><th class="right">Open</th></tr></thead><tbody>
@php $last = null; @endphp
@foreach($rows as $p)
@php $group = $p['_unit'].':'.$p['_department']; @endphp
@if($group !== $last)
<tr class="os-group"><th colspan="{{ $office ? 9 : 10 }}" scope="colgroup">{{ $p['department'] === 'Not set' ? 'Department not set yet' : $p['department'] }}@unless($office) <span class="muted">{{ $p['office'] }}</span>@endunless</th></tr>
@php $last = $group; @endphp
@endif
<tr><td class="num">{{ $rows->firstItem() + $loop->index }}</td><td><span class="avatar avatar-sm avatar-round" aria-hidden="true">{{ $p['_initials'] }}</span></td>
<td><strong>{{ $p['name'] }}</strong>@if($p['_sample']) <span class="sample-badge">Sample data</span>@endif</td><td>{{ $p['designation'] }}@if($p['_leads'])<br><span class="pill pill-open">Head</span>@endif</td>@unless($office)<td>{{ $p['office'] }}</td>@endunless
<td><span class="id-chip">{{ $p['number'] }}</span></td><td><span class="gender gender-{{ in_array($p['_sex'], ['male', 'female'], true) ? $p['_sex'] : 'other' }}">{{ $p['gender'] }}</span></td>
<td>@if($p['_checked'])<span class="pill pill-open"><x-icon name="circle-check"/>Checked</span>@else<span class="pill">{{ $p['_complete'] }}%</span>@endif</td><td><x-status :active="$p['_active']" :label="$p['status']"/></td>
<td class="right"><a class="act act-blue" href="{{ ($p['_open'] ? '/staff/' : '/registry/staff/').$p['_id'] }}" aria-label="Open the record of {{ $p['name'] }}" title="Open record"><x-icon name="eye"/></a></td></tr>
@endforeach
</tbody></table></div><div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }}</span><x-pagination :rows="$rows"/></div>@endif
</x-card>
@endsection
