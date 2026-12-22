@extends('layout')
@section('title', 'AI settings')
@section('body')
@php $themes = ['groq' => 'orange', 'gemini' => 'blue', 'openai' => 'green']; $env = config('ai.env'); @endphp
<x-page-header title="AI settings" subtitle="KEMIS chooses the AI service and the model the whole portal uses.">
@if($on)<form method="post">@csrf<input type="hidden" name="action" value="off"><x-button variant="danger-outline" icon="circle-x" data-confirm="Switch AI off for the whole portal?">Switch AI off</x-button></form>@endif
</x-page-header>
<section class="ai-now {{ $on ? 'bh-green' : 'bh-orange' }}"><span class="bh-icon"><x-icon name="{{ $on ? 'sparkles' : 'circle-x' }}" size="lg"/></span><div><strong>{{ $on ? $providers[$on->code]['label'].' is in use' : 'AI is off' }}</strong>
<p>{{ $on ? "Model: $on->model." : 'Everything in the portal still works by hand. Choose a service below.' }}</p></div></section>
<x-card><h2>What AI may be used for</h2><form method="post">@csrf<input type="hidden" name="action" value="rules">
@foreach($rules as $key => $p)@if($p->max === 1)<label>{{ str_replace(' (1 = yes)', '', $p->label) }}<select name="{{ $key }}"><option value="0" @selected(! $p->value)>No</option><option value="1" @selected($p->value)>Yes</option></select></label>@else<label>{{ $p->label }}<input type="number" name="{{ $key }}" min="{{ $p->min }}" max="{{ $p->max }}" value="{{ $p->value }}" required></label>@endif @endforeach
<x-button icon="check">Save</x-button></form></x-card>
<x-alert type="info">Photos of admission, staff and mark sheets carry people's names, and they are sent to the service in use. Use one the Board is allowed to share this information with.</x-alert>
<div class="ai-grid">
@foreach($providers as $code => $p)@php $row = $rows->get($code); $mine = $errors->any() && old('code') === $code; $models = json_decode($row->models ?? '[]', true) ?: []; $using = $on && $on->code === $code; $model = $row->model ?? (($env['provider'] ?? null) === $code && $env['model'] ? $env['model'] : $p['model']); @endphp
<section @class(['bh-panel', 'bh-'.($themes[$code] ?? 'purple'), 'ai-on' => $using])><header><span class="bh-icon"><x-icon name="sparkles" size="lg"/></span><div><h2>{{ $p['label'] }}</h2><p>{{ $p['cost'] }}</p></div>@if($using)<span class="ai-chip"><x-icon name="check"/>In use</span>@endif</header>
<div class="ai-body"><p class="muted">{{ $p['note'] }}</p>
<p><x-icon name="{{ $keys[$code] ? 'circle-check' : 'key-round' }}"/> {{ $keys[$code] ? 'The key is in .env.' : "No key yet. The person who looks after the server puts it in the .env file, on the line {$p['line']}. Get one at {$p['keys']}." }}</p>
<form method="post" autocomplete="off">@csrf<input type="hidden" name="action" value="save"><input type="hidden" name="code" value="{{ $code }}">
<label>Model<input name="model" required maxlength="120" list="models-{{ $code }}" value="{{ $mine ? old('model') : $model }}"></label>
<datalist id="models-{{ $code }}">@foreach($models ?: [$p['model']] as $m)<option value="{{ $m }}"></option>@endforeach</datalist>
<p class="muted">{{ $models ? count($models).' models listed by the service. Choose one that reads pictures.' : 'Press Test to load the list of models.' }}</p>
<x-button icon="check">Save model</x-button></form>
@if($keys[$code])<div class="ai-actions">
<form method="post">@csrf<input type="hidden" name="code" value="{{ $code }}"><x-button variant="secondary" size="sm" icon="monitor-check" name="action" value="test">Test</x-button></form>
@unless($using)<form method="post">@csrf<input type="hidden" name="code" value="{{ $code }}"><x-button variant="success" size="sm" icon="circle-check" name="action" value="use">Use this one</x-button></form>@endunless</div>
<p class="muted">{{ ($row->tested_at ?? null) ? 'Last worked on '.\Illuminate\Support\Carbon::parse($row->tested_at)->timezone('Africa/Lagos')->format('j M Y, H:i').'.' : 'Not tested with this model yet.' }}</p>@endif
</div></section>@endforeach
</div>
@endsection
