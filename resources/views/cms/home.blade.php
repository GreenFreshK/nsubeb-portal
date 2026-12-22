@extends('layout')
@section('title', 'Edit the website')
@section('body')
<x-page-header title="Edit the website" subtitle="Change what visitors see. Choose a part, edit it, then save and publish.">
<x-button href="/" variant="secondary" icon="eye" target="_blank" rel="noopener">View the website</x-button>
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($waiting)<x-alert type="info">{{ $waiting }} {{ $waiting === 1 ? 'change is' : 'changes are' }} waiting for approval. <a href="/admin/website/all?state=submitted">Open the list</a></x-alert>@endif
<nav class="web-jump" aria-label="Parts of the website">@foreach(config('website.sections') as $key => [$title, $words, $icon])<a href="#part-{{ $key }}"><x-icon :name="$icon"/><span><strong>{{ $title }}</strong><small>{{ $parts[$key]['list']->count() }}</small></span></a>@endforeach</nav>
<div class="web-parts">
@foreach(config('website.sections') as $key => [$title, $words, $icon, $types, $group])
<x-card id="part-{{ $key }}"><div class="web-head"><div class="ba-title"><span class="ba-badge"><x-icon :name="$icon"/></span><div><h2>{{ $title }}</h2><p class="muted">{{ $words }}</p></div></div>
<div class="web-add">@foreach($parts[$key]['offer'] as $type)<a class="btn btn-secondary btn-sm" href="/admin/website/create?type={{ $type }}{{ $group ? '&group='.$group : '' }}"><x-icon name="plus"/>{{ $group ? 'Add a person' : 'Add: '.config('website.types.'.$type) }}</a>@endforeach</div></div>
@if($parts[$key]['list']->isEmpty())<p class="muted">Nothing here yet. This part stays hidden on the website until you publish something.</p>
@else<ul class="web-list">@foreach($parts[$key]['list'] as $row)
@php $v = $row->current; $image = $v->cover(); $busy = in_array($row->state, ['submitted', 'approved'], true); $move = in_array($row->type, config('website.ordered'), true) && $cms->can('edit') && $cms->may($row->type);
$before = $loop->first || $parts[$key]['list'][$loop->index - 1]->type !== $row->type; $after = $loop->last || $parts[$key]['list'][$loop->index + 1]->type !== $row->type; @endphp
<li id="e{{ $row->id }}">@if($image)<img loading="lazy" src="/admin/website/media/{{ $image->key }}?small=1" width="48" height="60" alt="" @class(['logo' => $row->type === 'branding'])>@else<span class="web-none" aria-hidden="true"><x-icon :name="$v->options['icon'] ?? $icon"/></span>@endif
<div class="web-what"><strong>{{ $v->title }}</strong><small>{{ $v->options['role'] ?? (isset($v->options['place']) ? config('website.places.'.$v->options['place']).(isset($v->options['page']) ? ': '.config('website.pages.'.$v->options['page']) : '') : null) ?? (isset($v->options['value']) ? number_format((float) $v->options['value']) : config('website.types.'.$row->type)) }}</small></div>
@if($busy)<span class="pill pill-warn">Waiting for approval</span>@elseif($row->live && $row->state !== 'published')<span class="pill pill-warn">Change not published</span>@elseif($row->live)<span class="pill pill-open">On the website</span>@else<span class="pill">Not on the website</span>@endif
<div class="web-acts">
@if($move)@foreach(['up' => ['arrow-down', $before], 'down' => ['arrow-down', $after]] as $way => [$arrow, $end])<form method="post" action="/admin/website/{{ $row->id }}/shift">@csrf<input type="hidden" name="way" value="{{ $way }}"><button class="act act-blue act-{{ $way }}" @disabled($end) aria-label="Move {{ $v->title }} {{ $way }}" title="Move {{ $way }}"><x-icon :name="$arrow"/></button></form>@endforeach @endif
<a class="btn btn-ghost btn-sm" href="/admin/website/{{ $row->id }}" aria-label="Details of {{ $v->title }}">Details</a>
@if(! $busy && $cms->can('edit') && $cms->may($row->type))<a class="btn btn-secondary btn-sm" href="/admin/website/{{ $row->id }}/edit" aria-label="Edit {{ $v->title }}"><x-icon name="pencil"/>Edit</a>@endif</div></li>
@endforeach</ul>@endif</x-card>
@endforeach
</div>
@if($cms->can('settings'))<x-card><div class="ba-title"><span class="ba-badge"><x-icon name="shield"/></span><div><h2>Who approves a change</h2><p class="muted">{{ $cms->two() ? 'Now: a second officer must approve every change before visitors see it.' : 'Now: an officer who may publish can put a change on the website alone.' }}</p></div></div>
<form method="post" action="/admin/website">@csrf<input type="hidden" name="two" value="{{ $cms->two() ? 0 : 1 }}"><button class="btn btn-secondary">{{ $cms->two() ? 'Let one officer publish alone' : 'Ask for a second officer' }}</button></form></x-card>@endif
@endsection
