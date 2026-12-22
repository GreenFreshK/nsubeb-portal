@extends('layout')
@section('title', 'Staff lists')
@section('body')
@php $was = old('action'); $titles = ['highest' => ['Highest qualification', 'graduation-cap', 'e.g. NCE'], 'higher' => ['Types of higher degree', 'graduation-cap', 'e.g. MPhil'], 'teaching' => ['Teaching qualifications', 'presentation', 'e.g. PDE'],
  'specialization' => ['Areas of specialization', 'book-open', 'e.g. Adult Education, Fine Arts'], 'rank' => ['Ranks', 'trending-up', 'e.g. Master Teacher'], 'designation' => ['Designations', 'briefcase', 'e.g. Laboratory Attendant'], 'grade' => ['Grade levels', 'layers', 'e.g. GL 11'], 'employer' => ['Employers', 'building-2', 'e.g. NYSC'],
  'subeb-department' => ['SUBEB departments', 'building-2', 'e.g. Legal Unit'], 'lgea-department' => ['LGEA departments', 'map', 'e.g. Adult Education'], 'office-designation' => ['Management designations', 'briefcase', 'e.g. Legal Officer']]; @endphp
<x-page-header title="Staff lists" subtitle="Staff choose from these lists on their record. They cannot type their own, so the figures can be compared.">
<x-button href="/standards/subjects" variant="secondary" icon="book">Subjects</x-button>
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<nav class="tr-range" aria-label="Lists">@foreach($titles as $key => $t)<a href="#{{ $key }}">{{ $t[0] }}</a>@endforeach</nav>
@foreach($lists as $key => $l)
<section class="card" id="{{ $key }}"><div class="ba-title"><span class="ba-badge"><x-icon :name="$titles[$key][1]"/></span><div><h2>{{ $titles[$key][0] }}</h2><p class="muted">A new name also shows on staff who already have it. A removed one stays on their records.</p></div></div>
<form method="post" action="/staff-lists">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="action" value="add"><div class="ll-filter"><label>New names <small class="muted">(separate them with {{ str_ends_with($key, '-department') ? 'a semicolon ;' : 'commas' }})</small><input name="names" maxlength="1000" value="{{ $was === 'add' && old('list') === $key ? old('names') : '' }}" placeholder="{{ $titles[$key][2] }}"></label><button class="btn"><x-icon name="plus"/>Add</button></div>
@if($key === 'highest')<div class="sl-marks"><label class="check"><input type="checkbox" name="higher" value="1"> Higher degree: ask which type</label><label class="check"><input type="checkbox" name="qualified" value="1"> With a teaching qualification: ask which one</label></div>
@elseif($key === 'office-designation')<div class="sl-marks"><label class="check"><input type="checkbox" name="leads" value="1"> Leads a department: shown first, and only the office can give it</label></div>
@elseif($key === 'employer')<div class="sl-marks"><label class="check"><input type="checkbox" name="paid" value="1"> Paid by government: ask file number, grade level and rank</label></div>@endif</form>
<ul class="zn-list">@foreach($l->active as $x)<li>@if($x->code === App\StaffLists::HEAD)<form><input value="{{ $x->name }}" disabled aria-label="Name"><span class="pill">{{ number_format($used[$x->id] ?? 0) }} staff</span><span class="muted">Used on certificates, so it stays</span></form>@else<form method="post" action="/staff-lists">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="id" value="{{ $x->id }}">
<input name="name" maxlength="80" value="{{ $was === 'rename' && (int) old('id') === (int) $x->id ? old('name') : $x->name }}" aria-label="Name"><span class="pill">{{ number_format($used[$x->id] ?? 0) }} staff</span>
<button class="btn btn-secondary btn-sm" name="action" value="rename"><x-icon name="check"/>Save name</button><button class="btn btn-danger-outline btn-sm" name="action" value="remove" data-confirm="Stop offering {{ $x->name }}? Staff who already have it keep it."><x-icon name="x"/>Remove</button></form>@endif</li>@endforeach</ul>
@if($l->removed->isNotEmpty())<h3>Removed</h3><ul class="zn-list">@foreach($l->removed as $x)<li><form method="post" action="/staff-lists">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="id" value="{{ $x->id }}"><strong>{{ $x->name }}</strong><button class="btn btn-secondary btn-sm" name="action" value="restore"><x-icon name="undo-2"/>Bring back</button></form></li>@endforeach</ul>@endif
</section>
@endforeach
@endsection
