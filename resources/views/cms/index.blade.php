@extends('layout')
@section('title','Website management')
@section('body')
@include('cms.nav')
<div class="row"><h1>All content and drafts</h1>
@if($cms->can('create'))<form action="/admin/website/create" class="row">
<label>New content type<select name="type">@foreach(config('website.types') as $code=>$name)
@if(!isset(config('website.privileged')[$code])||$cms->can(config('website.privileged')[$code]))<option value="{{ $code }}">{{ $name }}</option>@endif
@endforeach</select></label><button>Create</button></form>@endif</div>
<form class="card row"><label>Search titles<input name="q" value="{{ request('q') }}"></label>
<label>Content<select name="type"><option value="">All types</option>@foreach(config('website.types') as $code=>$name)<option value="{{ $code }}" @selected(request('type')===$code)>{{ $name }}</option>@endforeach</select></label>
<label>Workflow<select name="state"><option value="">All states</option>@foreach(['draft','submitted','approved','published','withdrawn','archived'] as $s)<option @selected(request('state')===$s)>{{ $s }}</option>@endforeach</select></label><button>Filter</button><a href="/admin/website/all">Clear</a></form>
<section class="card">@forelse($entries as $row)
<a class="line row" href="/admin/website/{{ $row->id }}"><div><small>{{ config('website.types.'.$row->type) }} / v{{ $row->sequence }}</small><br>{{ $row->current->title }}</div><span>{{ ucfirst($row->state) }} {{ $row->live?' / Release v'.$row->live:'' }} &rarr;</span></a>
@empty<p>No matching items.</p>@endforelse
@include('cms.pager',['rows'=>$entries])</section>@endsection