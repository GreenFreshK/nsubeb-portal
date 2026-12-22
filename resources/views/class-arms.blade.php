@extends('layout')
@section('title', 'Classes and arms')
@section('body')
@php $again = old('action') === 'add'; $error = $errors->first(); @endphp
<div class="cs-head">
<div><h1>Classes and arms</h1><p class="muted">Arms are registered once for each class and stay from session to session.</p></div>
<div class="cs-head-actions">
@if($schools->count() > 1)<form method="get" class="cs-picker"><label for="school">School</label><select id="school" name="school" data-searchable data-autosubmit>
<option value="">Choose a school</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select>
<noscript><x-button size="sm" variant="secondary">Show</x-button></noscript></form>@endif
@if($manage && $levels->isNotEmpty())<button type="button" class="btn btn-success" data-open="modal-arms"><x-icon name="plus"/>Add arms</button>@endif
</div></div>

@if(! $school)
<x-card><x-empty icon="school" title="Choose a school">Pick a school above to see its classes and arms.</x-empty></x-card>
@else
<div class="cs-banner"><span class="cs-avatar" aria-hidden="true">{{ App\Ui::initials($school->name) }}</span>
<div class="cs-banner-text"><h2>{{ $school->name }}</h2><span>{{ $school->lgea }}{{ $session ? ' · Learners counted in '.$session->name : '' }}</span></div>
@if($manage)<span class="pill pill-open"><x-icon name="check"/> You can register arms</span>@else<span class="pill"><x-icon name="eye"/> View only</span>@endif</div>
@unless($manage)<x-alert type="info">Arms are registered by the school's EMIS officer or head, or by the LGEA office or headquarters.</x-alert>@endunless

@if($levels->isEmpty())
<x-card><x-empty icon="presentation" title="No classes">Headquarters has not set the classes of this school yet.</x-empty></x-card>
@endif
@foreach($levels->groupBy('education') as $education => $list)
<section class="cs-level"><h3 class="cs-level-title">{{ $education }} <span class="pill">{{ $list->count() }} {{ Str::plural('class', $list->count()) }}</span></h3>
<div class="cs-grid">@foreach($list as $l)
<article class="cs-class {{ $l->arms->isEmpty() ? 'is-empty' : '' }}"><header><div><h4>{{ $l->name }}</h4><span class="muted">{{ $l->arms->isEmpty() ? 'No arms' : $l->arms->count().' '.Str::plural('arm', $l->arms->count()) }} · {{ $l->learners }} {{ Str::plural('learner', $l->learners) }}</span></div></header>
@if($l->arms->isEmpty())<p class="cs-none">Learners are admitted straight into {{ $l->name }}.</p>@else
<ul class="ca-list">@foreach($l->arms as $a)<li><strong>{{ $a->name }}</strong><span class="muted">{{ $a->learners }} {{ Str::plural('learner', $a->learners) }}</span>
@if($manage)<button type="button" class="icon-btn" data-open="modal-arm-{{ $a->id }}" aria-label="Rename {{ $a->name }}" title="Rename"><x-icon name="pencil"/></button>
<form method="post" action="/class-arms">@csrf<input type="hidden" name="action" value="delete"><input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="arm_id" value="{{ $a->id }}"><button class="icon-btn" data-confirm="Delete {{ $a->name }}?" aria-label="Delete {{ $a->name }}" title="Delete" @disabled($a->learners)><x-icon name="trash-2"/></button></form>@endif</li>@endforeach</ul>@endif
@if($manage)<footer><button type="button" class="btn btn-secondary btn-sm" data-open="modal-arms-{{ $l->id }}"><x-icon name="plus"/>Add arms</button></footer>@endif</article>
@endforeach</div></section>
@endforeach

@if($manage)
@foreach([null, ...$levels] as $l)@php $mine = $again && (int) old('for') === (int) ($l->id ?? 0); @endphp
<x-modal :id="$l ? 'modal-arms-'.$l->id : 'modal-arms'" :title="$l ? 'Add arms to '.$l->name : 'Add arms'" :data-auto-open="$mine">
@if($mine)<x-alert type="danger">{{ $error }}</x-alert>@endif
<form method="post" action="/class-arms">@csrf<input type="hidden" name="action" value="add"><input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="for" value="{{ $l->id ?? 0 }}">
@if($l)<input type="hidden" name="levels[]" value="{{ $l->id }}">@else
<fieldset class="ca-set"><legend>Classes</legend><label class="ca-pick"><input type="checkbox" data-check-all="levels"><span>All</span></label>@foreach($levels as $x)<label class="ca-pick"><input type="checkbox" name="levels[]" value="{{ $x->id }}" data-check-group="levels" @checked($mine && in_array((string) $x->id, (array) old('levels')))><span>{{ $x->name }}</span></label>@endforeach</fieldset>@endif
<fieldset class="ca-set"><legend>Arms</legend>@foreach(App\ClassArms::LETTERS as $x)@php $has = $l && $l->arms->contains('arm', $x); @endphp<label class="ca-pick"><input type="checkbox" name="arms[]" value="{{ $x }}" @checked($has || ($mine && in_array($x, (array) old('arms')))) @disabled($has)><span>{{ $x }}</span></label>@endforeach</fieldset>
<label>Other names <small class="muted">(optional, separated by commas)</small><input name="other" maxlength="300" value="{{ $mine ? old('other') : '' }}" placeholder="e.g. Gold, Diamond"></label>
@if($l ? $l->arms->isEmpty() && $l->learners : $levels->contains(fn ($x) => $x->arms->isEmpty() && $x->learners))<p class="muted">Learners already in a class without arms go into the first arm you add.</p>@endif
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save arms</x-button></div></form></x-modal>
@endforeach
@foreach($levels->flatMap->arms as $a)@php $mine = old('action') === 'rename' && (int) old('arm_id') === $a->id; @endphp
<x-modal :id="'modal-arm-'.$a->id" :title="'Rename '.$a->name" :data-auto-open="$mine">
@if($mine)<x-alert type="danger">{{ $error }}</x-alert>@endif
<form method="post" action="/class-arms">@csrf<input type="hidden" name="action" value="rename"><input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="arm_id" value="{{ $a->id }}">
<label>Arm<input name="name" required maxlength="20" value="{{ $mine ? old('name') : $a->arm }}"></label><p class="muted">Its learners and teachers stay in it. Closed sessions keep the old name.</p>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save</x-button></div></form></x-modal>
@endforeach
@endif
@endif
@endsection
