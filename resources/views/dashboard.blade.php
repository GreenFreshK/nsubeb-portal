@extends('layout')
@section('title','Overview')
@section('body')
@php
  $board = App\Dashboard::figures(auth()->user());
  $titles = ['hq' => 'Statewide overview', 'lgea' => 'LGEA overview', 'school' => 'School overview', 'teacher' => 'My teaching overview', 'learner' => 'My overview', 'none' => 'Overview'];
  $colors = ['blue', 'green', 'orange', 'purple', 'red', 'blue'];
  $summary = in_array($board['role'], ['hq', 'lgea'], true) ? (new App\Reports\LgeasReport)->rows([]) : [];
  $hero = $board['role'] === 'school' ? App\Dashboard::school($board['context']) : null;
@endphp
@if($hero)
<x-hero :title="$hero['name']" :subtitle="$hero['location'] ?: null" :initials="$hero['initials']" :chips="$hero['chips']"/>
@else
<x-page-header :title="$titles[$board['role']]" :subtitle="$board['context'] ? Illuminate\Support\Facades\DB::table('units')->where('id', $board['context'])->value('name') : null">
  @if(app(App\Publishing::class)->can('view'))<x-button href="/admin/website" variant="secondary" icon="globe">Edit the website</x-button>@endif
  @if($manage)<x-button href="/access" variant="secondary" icon="key-round">Manage access</x-button>@endif
</x-page-header>
@endif
@if($board['figures'])
<section class="stats" aria-label="Key figures">
@foreach($board['figures'] as $f)<x-stat :label="$f['label']" :value="$f['value']" :icon="$f['icon']" :href="$f['url']" :sub="$f['sub']" :color="$colors[$loop->index % 6]"/>@endforeach
</section>
@endif
@if($hero)
<x-card title="Quick links">
  <div class="quick-links">
    @if(App\Ops::can('learner.view', $board['context']))<a href="/learners"><x-icon name="graduation-cap"/>Learner directory</a>@endif
    @if(App\Ops::can('learner.create', $board['context']))<a href="/registry/learner?unit={{ $board['context'] }}#register"><x-icon name="user-plus"/>Admit a learner</a>@endif
    @if(App\Ops::can('staff.view', $board['context']))<a href="/staff"><x-icon name="users"/>Teachers and staff</a>@endif
    @if(App\Ops::can('attendance.view', $board['context']))<a href="/attendance"><x-icon name="calendar-check"/>Attendance</a>@endif
    @if(App\Ops::can('results.view', $board['context']))<a href="/results"><x-icon name="clipboard-check"/>Results</a>@endif
    @if(App\Ops::can('cards.view', $board['context']))<a href="/cards"><x-icon name="id-card"/>Identity cards</a>@endif
    <a href="/registry/school/{{ $board['context'] }}"><x-icon name="school"/>School profile</a>
  </div>
</x-card>
@endif
@if($summary)
<x-card>
  <div class="card-header"><div><h2><span class="card-title-icon"><x-icon name="map"/></span>Schools by LGEA</h2><span class="sub">Live figures for the LGEAs in your jurisdiction</span></div><a class="btn btn-secondary btn-sm" href="/lgeas"><x-icon name="building-2"/>LGEA offices</a></div>
  <div class="table-wrap plain"><table>
  <thead><tr><th>#</th><th>LGEA</th><th>Schools</th><th>Learners</th><th>Staff</th></tr></thead>
  <tbody>@foreach($summary as $l)<tr><td class="num">#{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td><td><strong>{{ $l['name'] }}</strong></td><td><a class="count-pill" href="/schools?lgea={{ $l['_unit'] }}"><x-icon name="school"/>{{ number_format($l['schools']) }}</a></td><td>{{ number_format($l['learners']) }}</td><td>{{ number_format($l['staff']) }}</td></tr>@endforeach</tbody>
  <tfoot><tr><td></td><td>Total</td><td>{{ number_format(array_sum(array_column($summary, 'schools'))) }}</td><td>{{ number_format(array_sum(array_column($summary, 'learners'))) }}</td><td>{{ number_format(array_sum(array_column($summary, 'staff'))) }}</td></tr></tfoot>
  </table></div>
</x-card>
@endif
<x-card title="Organisation directory" id="directory">
  <div class="stats">
  @foreach(['school'=>['Schools','school'],'lgea'=>['Education authorities','map'],'department'=>['Departments','building-2'],'unit'=>['Administrative units','network']] as $kind=>[$label,$icon])
  <x-stat :label="$label" :value="$counts[$kind] ?? 0" :icon="$icon"/>
  @endforeach
  </div>
  @if($parents->isNotEmpty())
  <details class="card"><summary>Register an organisation</summary>
  <form method="post" action="/units" class="grid">@csrf
  <label>Name<input required name="name" maxlength="120"></label>
  <label>Unique code<input required name="code" maxlength="32"></label>
  <label>Type<select name="kind">@foreach(['school','lgea','department','unit'] as $kind)<option value="{{ $kind }}">{{ strtoupper($kind) }}</option>@endforeach</select></label>
  <label>Unit subtype<select name="subtype_id"><option value="">Standard</option>@foreach(Illuminate\Support\Facades\DB::table('catalog')->where(['type'=>'org','active'=>1])->get() as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></label>
  <label>Parent organisation<select name="parent_id">@foreach($parents as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->kind }})</option>@endforeach</select></label>
  <label>Geographical LGA (schools)<select name="lga_id">@foreach($lgas as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
  <label>Classification (schools)<select name="classification_id">@foreach($classes as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></label>
  <p class="muted">Schools require an LGEA parent. Register departments and LGEAs under headquarters.</p><div><x-button icon="plus">Register</x-button></div></form></details>
  @endif
  <h3>Organisations in your scope</h3>
  @include('list',['items'=>$units])
</x-card>
@endsection
