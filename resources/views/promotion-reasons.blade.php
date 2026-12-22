@extends('layout')
@section('title', 'Reasons')
@section('body')
@php $was = old('action'); $titles = ['dropout' => ['Why learners drop out', 'user-x', 'e.g. Flooding, Lost a parent'], 'repeated' => ['Why learners repeat', 'rotate-ccw', 'e.g. Changed school late']]; @endphp
<x-page-header title="Reasons for dropping out and repeating" subtitle="Schools choose from these lists. They cannot type their own, so the figures can be compared.">
<x-button href="/promotions" variant="secondary" icon="trending-up">Promotion</x-button>
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@foreach($lists as $key => $l)
<section class="card" id="{{ $key }}"><div class="ba-title"><span class="ba-badge"><x-icon :name="$titles[$key][1]"/></span><div><h2>{{ $titles[$key][0] }}</h2><p class="muted">A new name also shows on learners who already have the reason. A removed reason stays on their records.</p></div></div>
<form method="post" action="/promotion-reasons" class="ll-filter">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="action" value="add"><label>New reasons <small class="muted">(separate them with commas)</small><input name="names" maxlength="1000" value="{{ $was === 'add' && old('list') === $key ? old('names') : '' }}" placeholder="{{ $titles[$key][2] }}"></label><button class="btn"><x-icon name="plus"/>Add</button></form>
<ul class="zn-list">@foreach($l->active as $x)<li><form method="post" action="/promotion-reasons">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="id" value="{{ $x->id }}">
<input name="name" maxlength="80" value="{{ $was === 'rename' && (int) old('id') === (int) $x->id ? old('name') : $x->name }}" aria-label="Reason"><span class="pill">{{ number_format($n = $used[$x->id] ?? 0) }} {{ Str::plural('learner', $n) }}</span>
<button class="btn btn-secondary btn-sm" name="action" value="rename"><x-icon name="check"/>Save name</button><button class="btn btn-danger-outline btn-sm" name="action" value="remove" data-confirm="Stop offering {{ $x->name }}? Learners who already have it keep it."><x-icon name="x"/>Remove</button></form></li>@endforeach</ul>
@if($l->removed->isNotEmpty())<h3>Removed</h3><ul class="zn-list">@foreach($l->removed as $x)<li><form method="post" action="/promotion-reasons">@csrf<input type="hidden" name="list" value="{{ $key }}"><input type="hidden" name="id" value="{{ $x->id }}"><strong>{{ $x->name }}</strong><button class="btn btn-secondary btn-sm" name="action" value="restore"><x-icon name="undo-2"/>Bring back</button></form></li>@endforeach</ul>@endif
</section>
@endforeach
@endsection
