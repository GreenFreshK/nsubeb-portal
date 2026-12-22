@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
@php
$was = $errors->any() ? old('action') : null; $base = $bank->id ?? 0;
$themes = ['purple', 'green', 'orange', 'blue']; $icons = ['users-round', 'pencil-line', 'sparkles', 'layers'];
$about = ['behaviour_domain-affective' => ['Attitude, character and conduct', ['Politeness', 'Neatness', 'Cooperation']], 'behaviour_domain-psychomotor' => ['Practical work with the hands and body', ['Drawing and painting', 'Sports and games', 'Music and dance']]];
$range = fn ($c) => $c['min'] === null ? 'Any average' : rtrim(rtrim(number_format($c['min'], 2), '0'), '.').' – '.rtrim(rtrim(number_format($c['max'], 2), '0'), '.').'%';
@endphp
<div class="bh-tiles">
@foreach($domains as $d)<a class="bh-tile bh-{{ $themes[$loop->index % 4] }}" href="#skills-{{ $d->id }}"><span class="bh-icon"><x-icon name="{{ $icons[$loop->index % 4] }}" size="lg"/></span><span><strong>{{ $traits->where('parent_id', $d->id)->where('active', 1)->count() }}</strong>{{ $d->name }} skills</span></a>@endforeach
<a class="bh-tile bh-orange" href="#ratings"><span class="bh-icon"><x-icon name="trending-up" size="lg"/></span><span><strong>{{ $ratings->where('active', 1)->count() }}</strong>Ratings in the key</span></a>
<a class="bh-tile bh-blue" href="#comments"><span class="bh-icon"><x-icon name="notebook-pen" size="lg"/></span><span><strong>{{ count($comments) }}</strong>Ready comments</span></a>
</div>

<div class="bh-domains">
@foreach($domains as $d)@php $rows = $traits->where('parent_id', $d->id)->sortBy('position')->values(); $theme = $themes[$loop->index % 4]; $group = 'skills-'.$d->id; $name = strtolower($d->name); [$line, $hints] = $about[$d->code] ?? ['Rated for each learner', ['Name of the skill']];
$again = $was === 'traits' && (int) old('parent_id') === (int) $d->id; @endphp
<section class="bh-panel bh-{{ $theme }}" id="{{ $group }}"><header><span class="bh-icon"><x-icon name="{{ $icons[$loop->index % 4] }}" size="lg"/></span><div><h2>{{ $d->name }} skills</h2><p>{{ $line }}</p></div>
<button type="button" class="btn bh-add" data-open="modal-add-{{ $d->id }}"><x-icon name="plus"/>Add skills</button></header>
@if($rows->isEmpty())<x-empty icon="user-check" title="No {{ $name }} skills yet">Use Add skills to enter one or many at once.</x-empty>@else
<form method="post" id="{{ $group }}-form">@csrf<input type="hidden" name="action" value="traits-delete">
<div class="bh-bar"><label class="check"><input type="checkbox" data-check-all="{{ $group }}"> Select all</label><span class="bh-selected" data-check-bar="{{ $group }}" hidden><span><strong data-check-count="{{ $group }}">0</strong> selected</span><x-button size="sm" variant="danger" icon="trash-2" data-confirm="Delete the selected {{ $name }} skills? A skill learners have been rated on is kept.">Delete selected</x-button></span></div></form>
<ol class="bh-list">@foreach($rows as $t)<li @class(['bh-off' => ! $t->active])><input type="checkbox" name="ids[]" value="{{ $t->id }}" form="{{ $group }}-form" data-check-group="{{ $group }}" aria-label="Select {{ $t->name }}"><span class="bh-no">{{ $loop->iteration }}</span><span class="bh-name">{{ $t->name }}</span>@unless($t->active)<span class="pill">Inactive</span>@endunless
<span class="bh-actions"><button type="button" class="icon-btn" data-open="modal-edit-{{ $t->id }}" aria-label="Edit {{ $t->name }}" title="Edit"><x-icon name="pencil"/></button>
<form method="post">@csrf<input type="hidden" name="action" value="traits-delete"><input type="hidden" name="ids[]" value="{{ $t->id }}"><button class="icon-btn bh-del" data-confirm="Delete {{ $t->name }}? It is kept if learners have been rated on it." aria-label="Delete {{ $t->name }}" title="Delete"><x-icon name="trash-2"/></button></form></span></li>@endforeach</ol>@endif
</section>
<x-modal id="modal-add-{{ $d->id }}" title="Add {{ $name }} skills" class="modal-wide bh-modal bh-{{ $theme }}" :data-auto-open="$again">
@if($again)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="traits"><input type="hidden" name="parent_id" value="{{ $d->id }}">
<p class="muted">Enter one skill in each box. Empty boxes are ignored.</p>
<div class="assign-rows" id="rows-{{ $d->id }}" data-rows="skill-template">@foreach($again ? (array) old('name') : array_fill(0, 3, '') as $i => $v)@include('standards._skill-row', ['name' => $v, 'hint' => 'e.g. '.($hints[$i % count($hints)])])@endforeach</div>
<button type="button" class="bh-more" data-row-add="rows-{{ $d->id }}"><x-icon name="plus"/>Add another skill</button>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save skills</x-button></div></form></x-modal>
@foreach($rows as $t)@php $mine = $was === 'trait' && (int) old('id') === (int) $t->id; @endphp
<x-modal id="modal-edit-{{ $t->id }}" title="Edit {{ $t->name }}" class="modal-wide bh-modal bh-{{ $theme }}" :data-auto-open="$mine">
@if($mine)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="trait"><input type="hidden" name="id" value="{{ $t->id }}">
<label>Skill<input name="name" required maxlength="60" value="{{ $mine ? old('name') : $t->name }}"></label>
<div class="grid"><label>Group<select name="parent_id" data-plain>@foreach($domains as $x)<option value="{{ $x->id }}" @selected((int) ($mine ? old('parent_id') : $t->parent_id) === (int) $x->id)>{{ $x->name }}</option>@endforeach</select></label>
<label>Place in the list<input type="number" name="position" required min="1" max="99" value="{{ $mine ? old('position') : max(1, $t->position) }}"></label>
<label>Status<select name="active" data-plain><option value="1" @selected($mine ? old('active') : $t->active)>Active: teachers rate it</option><option value="0" @selected(! ($mine ? old('active') : $t->active))>Inactive: hidden from new results</option></select></label></div>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save changes</x-button></div></form></x-modal>@endforeach
@endforeach
</div>

<section class="bh-panel bh-orange" id="ratings"><header><span class="bh-icon"><x-icon name="trending-up" size="lg"/></span><div><h2>Rating key</h2><p>What each number means when teachers rate a skill</p></div>
<button type="button" class="btn bh-add" data-open="modal-add-ratings"><x-icon name="plus"/>Add ratings</button></header>
@if($ratings->isEmpty())<x-empty icon="trending-up" title="No ratings yet">Use Add ratings to enter the whole key at once.</x-empty>@else
<div class="bh-ratings">@foreach($ratings as $x)<article @class(['bh-rating', 'bh-off' => ! $x->active])><span class="bh-value">{{ $x->position }}</span><strong>{{ $x->name }}</strong><span class="bh-actions"><button type="button" class="icon-btn" data-open="modal-rating-{{ $x->id }}" aria-label="Edit rating {{ $x->position }}" title="Edit"><x-icon name="pencil"/></button>
<form method="post">@csrf<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="{{ $x->id }}"><button class="icon-btn bh-del" data-confirm="Delete rating {{ $x->position }}, {{ $x->name }}? It is kept if learners have been given it." aria-label="Delete rating {{ $x->position }}" title="Delete"><x-icon name="trash-2"/></button></form></span></article>@endforeach</div>@endif
</section>
@php $again = $was === 'ratings'; @endphp
<x-modal id="modal-add-ratings" title="Add ratings" class="modal-wide bh-modal bh-orange" :data-auto-open="$again">
@if($again)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="ratings">
<p class="muted">Give each number a meaning. The highest number is the best rating a teacher can give.</p>
<div class="assign-rows" id="rows-ratings" data-rows="rating-template">@foreach($again ? (array) old('value') : array_fill(0, 2, '') as $i => $v)@include('standards._rating-row', ['value' => $v, 'name' => $again ? old("label.$i") : ''])@endforeach</div>
<button type="button" class="bh-more" data-row-add="rows-ratings"><x-icon name="plus"/>Add another rating</button>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save ratings</x-button></div></form></x-modal>
@foreach($ratings as $x)@php $mine = $was === 'rating' && (int) old('id') === (int) $x->id; @endphp<x-modal id="modal-rating-{{ $x->id }}" title="Edit rating {{ $x->position }}" class="bh-modal bh-orange" :data-auto-open="$mine">
@if($mine)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="rating"><input type="hidden" name="id" value="{{ $x->id }}">
<div class="bh-one"><span class="bh-value">{{ $x->position }}</span><label>What it means<input name="name" required maxlength="40" value="{{ $mine ? old('name') : $x->name }}"></label></div>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save changes</x-button></div></form></x-modal>@endforeach

<section class="bh-panel bh-blue" id="comments"><header><span class="bh-icon"><x-icon name="notebook-pen" size="lg"/></span><div><h2>Comment bank</h2><p>Ready comments teachers and head teachers can pick and change on each result</p></div>
<button type="button" class="btn bh-add" data-open="modal-add-comments"><x-icon name="plus"/>Add comments</button></header>
@if(! $comments)<x-empty icon="notebook-pen" title="No comments yet">Use Add comments to enter one or many at once.</x-empty>@else
<form method="post" id="comments-form">@csrf<input type="hidden" name="action" value="comments-delete"><input type="hidden" name="base" value="{{ $base }}"><input type="hidden" name="back" value="/standards/behaviour#comments">
<div class="bh-bar"><label class="check"><input type="checkbox" data-check-all="comments"> Select all</label><span class="bh-selected" data-check-bar="comments" hidden><span><strong data-check-count="comments">0</strong> selected</span><x-button size="sm" variant="danger" icon="trash-2" data-confirm="Delete the selected comments from the bank?">Delete selected</x-button></span></div></form>
<div class="bh-comments">@foreach($comments as $c)<article class="bh-comment"><header><input type="checkbox" name="keys[]" value="{{ $c['key'] }}" form="comments-form" data-check-group="comments" aria-label="Select the comment for {{ $range($c) }}"><span class="bh-badge">{{ $range($c) }}</span>
<span class="bh-actions"><button type="button" class="icon-btn" data-open="modal-comment-{{ $c['key'] }}" aria-label="Edit the comment for {{ $range($c) }}" title="Edit"><x-icon name="pencil"/></button>
<form method="post">@csrf<input type="hidden" name="action" value="comments-delete"><input type="hidden" name="base" value="{{ $base }}"><input type="hidden" name="back" value="/standards/behaviour#comments"><input type="hidden" name="keys[]" value="{{ $c['key'] }}"><button class="icon-btn bh-del" data-confirm="Delete this comment from the bank?" aria-label="Delete the comment for {{ $range($c) }}" title="Delete"><x-icon name="trash-2"/></button></form></span></header>
@if($c['teacher'])<div><span class="bh-who">Class teacher</span><p>{{ $c['teacher'] }}</p></div>@endif
@if($c['head'])<div><span class="bh-who">Head teacher</span><p>{{ $c['head'] }}</p></div>@endif</article>@endforeach</div>@endif
</section>
@php $again = $was === 'comments'; @endphp
<x-modal id="modal-add-comments" title="Add comments" class="modal-xl bh-modal bh-blue" :data-auto-open="$again">
@if($again)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="comments"><input type="hidden" name="base" value="{{ $base }}"><input type="hidden" name="back" value="/standards/behaviour#comments">
<p class="muted">Say which averages each comment is for, or leave them blank to offer it to every learner. You can add several comments for the same averages, so teachers have a choice.</p>
<div class="assign-rows" id="rows-comments" data-rows="comment-template">@foreach($again ? array_keys((array) old('teacher')) : [0] as $i)@include('standards._comment-row', ['c' => $again ? ['min' => old("min.$i"), 'max' => old("max.$i"), 'teacher' => old("teacher.$i"), 'head' => old("head.$i")] : []])@endforeach</div>
<button type="button" class="bh-more" data-row-add="rows-comments"><x-icon name="plus"/>Add another comment</button>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save comments</x-button></div></form></x-modal>
@foreach($comments as $c)@php $mine = $was === 'comment' && (int) old('key') === $c['key']; @endphp<x-modal id="modal-comment-{{ $c['key'] }}" title="Edit comment" class="modal-wide bh-modal bh-blue" :data-auto-open="$mine">
@if($mine)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post">@csrf<input type="hidden" name="action" value="comment"><input type="hidden" name="key" value="{{ $c['key'] }}"><input type="hidden" name="base" value="{{ $base }}"><input type="hidden" name="back" value="/standards/behaviour#comments">
@include('standards._comment-fields', ['c' => $mine ? ['min' => old('min'), 'max' => old('max'), 'teacher' => old('teacher'), 'head' => old('head')] : $c, 'many' => false])
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save changes</x-button></div></form></x-modal>@endforeach

<template id="skill-template">@include('standards._skill-row', ['name' => '', 'hint' => 'Name of the skill'])</template>
<template id="rating-template">@include('standards._rating-row', ['value' => '', 'name' => ''])</template>
<template id="comment-template">@include('standards._comment-row', ['c' => []])</template>
@endsection
