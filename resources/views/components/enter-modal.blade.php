{{-- Phase 3B one-click impersonation. The server re-checks every Phase 2 rule on submit; this only collects input. --}}
@props(['id', 'title', 'candidates', 'defaultMode' => 'act', 'root' => false, 'returnTo' => null])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title">
<form method="post" action="/impersonation">@csrf
<div class="modal-head"><h2 id="{{ $id }}-title">{{ $title }}</h2><button type="button" class="icon-btn" data-close aria-label="Close"><x-icon name="x"/></button></div>
<div class="modal-body">
@if($candidates->isEmpty())
  <x-alert type="warning">This unit has no active office user you can enter. Assign an office role at the unit first.</x-alert>
@else
  @if($root && $candidates->count() > 1)
  <label>Office user<select name="target">@foreach($candidates as $c)<option value="{{ $c->id }}">{{ $c->name }} &middot; {{ $c->roles }}</option>@endforeach</select></label>
  <small class="help">Chosen automatically: the office user with the widest permissions at this unit. You can pick another.</small>
  @else
  <input type="hidden" name="target" value="{{ $candidates->first()->id }}">
  <p>You will enter as <strong>{{ $candidates->first()->name }}</strong> ({{ $candidates->first()->roles }}).</p>
  @endif
  @php $modes = $candidates->first()->modes; $mode = in_array($defaultMode, $modes, true) ? $defaultMode : $modes[0]; @endphp
  <fieldset><legend>Mode</legend><div class="segmented">
    <label><input type="radio" name="mode" value="act" @checked($mode === 'act') @disabled(! in_array('act', $modes, true))>Act as</label>
    <label><input type="radio" name="mode" value="view" @checked($mode === 'view') @disabled(! in_array('view', $modes, true))>View only</label>
  </div></fieldset>
  <small class="help">Every action is recorded with your name and the account you entered. Password changes and result release stay blocked.</small>
  @if($returnTo)<input type="hidden" name="return_to" value="{{ $returnTo }}">@endif
@endif
</div>
<div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button>@if($candidates->isNotEmpty())<button class="btn"><x-icon name="door-open"/>Enter</button>@endif</div>
</form>
</dialog>
