@extends('layout')
@section('title','Organisation')
@section('body')
<a href="/dashboard">&larr; Directory</a><section class="card"><small>{{ $unit->kind }} / {{ $unit->code }}</small><h1>{{ $unit->name }}</h1>
@if($children->count())<h2>Reporting organisations</h2>@include('list',['items'=>$children])@endif</section>
@if($unit->kind!=='hq' && (App\Ops::can('impersonate.view') || App\Ops::can('impersonate.act')))
@php $office = App\Models\User::whereIn('id', Illuminate\Support\Facades\DB::table('assignments')->where('unit_id',$unit->id)->whereNull('revoked_at')->select('user_id'))->where('active',1)->whereNull('username')->orderBy('name')->get(); @endphp
<section class="card"><h2>Office users</h2>@forelse($office as $target)<div class="line">@if(App\Impersonation::modesFor($target))@include('operations.impersonate')@else<span>{{ $target->name }}</span> <small>Not available to you for impersonation</small>@endif</div>@empty<p>No office users are assigned to this unit, so there is nobody to view as.</p>@endforelse</section>
@endif
@if($unit->kind==='school'&&app(App\Education::class)->units('school.view')->where('id',$unit->id)->exists())<a href="/registry/school/{{ $unit->id }}">School profile</a>@endif
@if($unit->kind!=='hq'&&app(App\Education::class)->units('structure-manage')->where('id',$unit->id)->exists())
<details class="card"><summary>Administrative change</summary><form method="post">@csrf
<label>Official name<input name="name" required value="{{ $unit->name }}"></label>
<label>Parent<select name="parent_id">@foreach(app(App\Education::class)->units('structure-manage')->where('kind','!=','school')->where('id','!=',$unit->id)->orderBy('name')->get() as $p)<option value="{{ $p->id }}" @selected($p->id===$unit->parent_id)>{{ $p->name }}</option>@endforeach</select></label>
<label>Reason<input name="reason" required></label><button>Save change</button></form>
@foreach(Illuminate\Support\Facades\DB::table('unit_history')->where('unit_id',$unit->id)->latest('id')->get() as $event)<p>{{ $event->effective }} / {{ $event->name }} / {{ $event->reason }}</p>@endforeach</details>@endif
@endsection