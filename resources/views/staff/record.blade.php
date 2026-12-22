@extends('layout')
@section('title', $own ? 'My record' : $p->name)
@section('body')
@php
  $bad = $errors->any() ? old('step') : null;
  $was = fn (string $step, string $field, $now) => $bad === $step ? old($field) : $now;
  $date = fn ($d) => $d ? date('j M Y', strtotime($d)) : null;
  $name = fn ($id) => $p->names[$id]->name ?? null;
  $open = $bad ?: (session('next') ?: (collect($missing)->filter()->keys()->first() ?? 'personal'));
  $lock = fn (string $step) => ! $edit || ($closed && in_array($step, ['qualifications', 'appointment'], true));
  $highest = (int) $was('qualifications', 'highest', $p->d->highest);
  $teaching = array_map('intval', (array) $was('qualifications', 'teaching', $p->teaching->pluck('id')->all()));
  $subjects = array_map('intval', (array) $was('work', 'subjects', $p->subjects->pluck('id')->all()));
  $place = $p->office ? 'office' : 'school';
@endphp
<x-page-header :title="$own ? 'My record' : 'Staff record'" :subtitle="$own ? 'Fill in what is missing. You can stop after any part and come back later.' : $p->school.($p->office ? ($p->department ? ', '.$p->department : '') : ($p->lgea ? ', '.$p->lgea : ''))">
@unless($own)<x-button :href="$p->office ? '/office-staff?office='.$p->unit_id : '/staff?unit='.$p->unit_id" variant="secondary" icon="users">{{ $p->office ? 'Management staff' : 'Staff directory' }}</x-button>@endunless
@if($office)<form method="post" action="{{ $action }}">@csrf @if($p->d->checked_at)<button class="btn btn-secondary" name="step" value="open" data-confirm="Let {{ $p->name }} change qualifications and employment again?"><x-icon name="pencil"/>Open for changes</button>@else<button class="btn btn-success" name="step" value="check" data-confirm="Have you compared this record with the person's papers? Qualifications and employment are then closed to {{ $p->name }}."><x-icon name="check"/>Mark as checked</button>@endif</form>@endif
</x-page-header>
@if($errors->any() && ! $bad)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif

<section class="card sr-head" id="top">
<div class="sr-photo">@if($p->photo)<img src="/staff/{{ $p->id }}/photo?v={{ substr($p->photo, 0, 8) }}" alt="Passport photo of {{ $p->name }}">@else<x-icon name="circle-user"/>@endif</div>
<div class="sr-who"><h2>{{ $p->name }}</h2><p><span class="id-chip">{{ $p->identifier }}</span>@if($p->official) <span class="id-chip">File no. {{ $p->official }}</span>@endif</p>
<p class="muted"><x-icon :name="$p->office ? 'building-2' : 'school'"/>{{ $p->school }}</p>@if($p->board)<p class="muted"><x-icon name="send"/>{{ $p->board }}</p>@endif<p class="muted"><x-icon name="briefcase"/>{{ $p->office ? (collect([$name($p->designation), $p->department])->filter()->implode(', ') ?: 'Department not set yet') : $name($p->work).' staff'.($p->designation ? ', '.$name($p->designation) : '') }}</p></div>
<div class="sr-done"><strong>{{ $complete }}%</strong><progress value="{{ $complete }}" max="100">{{ $complete }}%</progress>
@if($p->d->checked_at)<span class="pill pill-open"><x-icon name="circle-check"/>Checked {{ $date($p->d->checked_at) }}{{ $checker ? ' by '.$checker : '' }}</span>@else<span class="muted">{{ $complete === 100 ? ($own ? "Complete. Your $place now checks it." : 'Complete, ready to be checked') : 'of the record is filled in' }}</span>@endif</div>
</section>

<nav class="sr-steps" aria-label="Parts of the record">@foreach($steps as $key => [$label, $icon])@php $n = count($missing[$key]); @endphp
<a href="#{{ $key }}" data-step-link="{{ $key }}" class="{{ $n ? '' : 'done' }}"><span class="sr-no"><x-icon :name="$n ? $icon : 'check'"/></span><span><strong>{{ $label }}</strong><small>{{ $n ? $n.' to fill in' : 'Complete' }}</small></span></a>@endforeach</nav>

<div id="staff-record" data-open="{{ $open }}">
{{-- 1. Personal details --}}
<section class="card sr-step" data-step="personal"><div class="ba-title"><span class="ba-badge"><x-icon name="circle-user"/></span><div><h2>Personal details</h2>@if($missing['personal'])<p class="muted">Missing: {{ implode(', ', $missing['personal']) }}</p>@endif</div></div>
@if($bad === 'personal')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="{{ $action }}" enctype="multipart/form-data">@csrf<input type="hidden" name="step" value="personal"><fieldset @disabled($lock('personal'))>
<div class="sr-passport"><label class="ba-drop"><canvas width="150" height="180" data-photo-view hidden></canvas><x-icon name="upload" size="lg"/><span data-photo-name>{{ $p->photo ? 'Change the passport photo' : 'Add a passport photo' }}</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo></label>
<p class="muted">Use a clear photo of the face on a plain background. A phone photo is fine.</p></div>
@if($office)<div class="grid sr-three"><label>First name<input name="first_name" maxlength="60" required value="{{ $was('personal', 'first_name', $p->first_name) }}"></label><label>Middle name<input name="middle_name" maxlength="60" value="{{ $was('personal', 'middle_name', $p->middle_name) }}"></label><label>Surname<input name="surname" maxlength="60" required value="{{ $was('personal', 'surname', $p->surname) }}"></label>
<label>Gender<select name="gender" required data-plain>@foreach($lists['gender'] as $x)<option value="{{ $x->code }}" @selected($was('personal', 'gender', $p->gender_code) === $x->code)>{{ $x->name }}</option>@endforeach</select></label><label>Date of birth<input type="date" name="birth" required max="{{ today()->toDateString() }}" value="{{ $was('personal', 'birth', $p->birth) }}"></label></div>
@else<dl class="sr-facts"><div><dt>Name</dt><dd>{{ $p->name }}</dd></div><div><dt>Gender</dt><dd>{{ $p->gender_name }}</dd></div><div><dt>Date of birth</dt><dd>{{ $date($p->birth) ?? 'Not set' }}</dd></div></dl>@if($own)<p class="muted">If your name, gender or date of birth is wrong, ask your {{ $place }} to correct it.</p>@endif @endif
<div class="grid"><label>Phone number<input type="tel" name="phone" maxlength="25" autocomplete="tel" placeholder="08031234567" value="{{ $was('personal', 'phone', $p->phone) }}"></label>
<label>{{ $own ? 'Your own email' : 'Own email' }} <small class="muted">(Gmail, Yahoo and so on)</small><input type="email" name="email" maxlength="150" autocomplete="email" value="{{ $was('personal', 'email', $p->email) }}"><small class="muted">A forgotten password is recovered through it.</small></label>
<label>State of origin<select name="state" id="sr-state"><option value="">Choose the state</option>@foreach($states as $state => $x)<option value="{{ $state }}" @selected($was('personal', 'state', $p->d->state) === $state)>{{ $state }}</option>@endforeach</select></label>
<label>Local government of origin<select name="lga" data-searchable data-filter-by="sr-state"><option value="">Choose the local government</option>@foreach($states as $state => $areas)@foreach($areas as $area)<option value="{{ $area }}" data-parent="{{ $state }}" @selected($was('personal', 'state', $p->d->state) === $state && $was('personal', 'lga', $p->d->lga) === $area)>{{ $area }}</option>@endforeach @endforeach</select></label>
<label>Religion<select name="religion" data-plain><option value="">Choose</option>@foreach($lists['religion'] as $x)<option value="{{ $x->code }}" @selected($was('personal', 'religion', $p->religion_code) === $x->code)>{{ $x->name }}</option>@endforeach</select></label>
<label>Residential address<input name="address" maxlength="160" autocomplete="street-address" value="{{ $was('personal', 'address', $p->address) }}"></label></div>
</fieldset>@unless($lock('personal'))<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save and continue</button></div>@endunless</form></section>

{{-- 2. Qualifications --}}
<section class="card sr-step" data-step="qualifications"><div class="ba-title"><span class="ba-badge"><x-icon name="graduation-cap"/></span><div><h2>Qualifications</h2>@if($missing['qualifications'])<p class="muted">Missing: {{ implode(', ', $missing['qualifications']) }}</p>@endif</div></div>
@if($bad === 'qualifications')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($lock('qualifications') && $own)<x-alert type="info">Your {{ $place }} has checked this part. Ask the {{ $place }} if something is wrong.</x-alert>@endif
<form method="post" action="{{ $action }}">@csrf<input type="hidden" name="step" value="qualifications"><fieldset @disabled($lock('qualifications'))>
<h3 class="sr-ask">Highest qualification <small class="muted">Choose one</small></h3>
<div class="sr-picks" role="radiogroup" aria-label="Highest qualification">@foreach($lists['staff_qualification'] as $x)<label class="sr-pick"><input type="radio" name="highest" value="{{ $x->id }}" required @checked($highest === (int) $x->id) data-higher="{{ $x->section === 'higher' ? 1 : 0 }}" data-teaching="{{ $x->mandatory ? 1 : 0 }}"><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div>
<div data-if="higher"><h3 class="sr-ask">Type of higher degree <small class="muted">Choose the highest</small></h3>
<div class="sr-picks" role="radiogroup" aria-label="Type of higher degree">@foreach($lists['higher_degree'] as $x)<label class="sr-pick"><input type="radio" name="higher_type" value="{{ $x->id }}" @checked((int) $was('qualifications', 'higher_type', $p->d->higher_type) === (int) $x->id)><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div></div>
<div data-if="teaching"><h3 class="sr-ask">Teaching qualification <small class="muted">Tick all you have</small></h3>
<div class="sr-picks">@foreach($lists['teaching_qualification'] as $x)<label class="sr-pick"><input type="checkbox" name="teaching[]" value="{{ $x->id }}" @checked(in_array((int) $x->id, $teaching, true))><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div></div>
<div class="grid"><label>Area of specialization<select name="specialization" data-searchable><option value="">Choose the area</option>@foreach($lists['specialization'] as $x)<option value="{{ $x->id }}" @selected((int) $was('qualifications', 'specialization', $p->d->specialization) === (int) $x->id)>{{ $x->name }}</option>@endforeach</select><small class="muted">The subject studied, e.g. Mathematics. If it is not in the list, ask headquarters to add it.</small></label></div>
</fieldset>@unless($lock('qualifications'))<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save and continue</button></div>@endunless</form></section>

{{-- 3. Employment --}}
<section class="card sr-step" data-step="appointment"><div class="ba-title"><span class="ba-badge"><x-icon name="briefcase"/></span><div><h2>Employment</h2>@if($missing['appointment'])<p class="muted">Missing: {{ implode(', ', $missing['appointment']) }}</p>@endif</div></div>
@if($bad === 'appointment')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($lock('appointment') && $own)<x-alert type="info">Your {{ $place }} has checked this part. Ask the {{ $place }} if something is wrong.</x-alert>@endif
<form method="post" action="{{ $action }}">@csrf<input type="hidden" name="step" value="appointment"><fieldset @disabled($lock('appointment'))>
<h3 class="sr-ask">Employer</h3>
<div class="sr-picks sr-small" role="radiogroup" aria-label="Employer">@foreach($lists['employer'] as $x)<label class="sr-pick"><input type="radio" name="employer" value="{{ $x->id }}" data-paid="{{ $x->eligible ? 1 : 0 }}" @checked((int) $was('appointment', 'employer', $p->d->employer) === (int) $x->id)><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div>
<div class="grid"><label>Date of first appointment<input type="date" name="first_appointed" max="{{ today()->toDateString() }}" value="{{ $was('appointment', 'first_appointed', $p->d->first_appointed) }}"></label>
<label>Place of first appointment<input name="first_place" maxlength="160" list="sr-places" placeholder="School or office" value="{{ $was('appointment', 'first_place', $p->d->first_place) }}"></label><datalist id="sr-places">@foreach($places as $x)<option value="{{ $x }}">@endforeach</datalist>
<label data-if="paid">File number<input name="official" maxlength="64" autocomplete="off" value="{{ $was('appointment', 'official', $p->official) }}"></label>
<label data-if="paid">Grade level<select name="grade" data-plain><option value="">Choose the grade level</option>@foreach($lists['grade_level'] as $x)<option value="{{ $x->id }}" @selected((int) $was('appointment', 'grade', $p->d->grade) === (int) $x->id)>{{ $x->name }}</option>@endforeach</select></label>
<label data-if="paid">Rank<select name="rank" data-searchable><option value="">Choose the rank</option>@foreach($lists['staff_rank'] as $x)<option value="{{ $x->id }}" @selected((int) $was('appointment', 'rank', $p->d->rank) === (int) $x->id)>{{ $x->name }}</option>@endforeach</select></label>
<label data-if="paid">Date of confirmation <small class="muted">(empty if not yet)</small><input type="date" name="confirmed_on" max="{{ today()->toDateString() }}" value="{{ $was('appointment', 'confirmed_on', $p->d->confirmed_on) }}"></label>
<label data-if="paid">Date of last promotion <small class="muted">(empty if not yet)</small><input type="date" name="promoted_on" max="{{ today()->toDateString() }}" value="{{ $was('appointment', 'promoted_on', $p->d->promoted_on) }}"></label></div>
</fieldset>@unless($lock('appointment'))<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save and continue</button></div>@endunless</form></section>

{{-- 4. Work in the school or office --}}
<section class="card sr-step" data-step="work"><div class="ba-title"><span class="ba-badge"><x-icon :name="$steps['work'][1]"/></span><div><h2>{{ $steps['work'][0] }}</h2>@if($missing['work'])<p class="muted">Missing: {{ implode(', ', $missing['work']) }}</p>@endif</div></div>
@if($bad === 'work')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="{{ $action }}">@csrf<input type="hidden" name="step" value="work"><fieldset @disabled($lock('work'))>
<dl class="sr-facts"><div><dt>Place of current appointment</dt><dd>{{ $p->school }}</dd></div>@if($p->office)<div><dt>Department</dt><dd>{{ $p->department ?? 'Not set yet' }}</dd></div>@endif<div><dt>Since</dt><dd>{{ $date($p->posted) }}</dd></div>@unless($office || $p->office)<div><dt>Category</dt><dd>{{ $name($p->work) }} staff</dd></div>@endunless</dl>
@if($office && ! $p->office)<h3 class="sr-ask">Category of staff</h3><div class="sr-picks sr-small" role="radiogroup" aria-label="Category of staff">@foreach($lists['work'] as $x)<label class="sr-pick"><input type="radio" name="work" value="{{ $x->id }}" data-teaches="{{ $x->eligible ? 1 : 0 }}" @checked((int) $was('work', 'work', $p->work) === (int) $x->id)><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div>@endif
<div class="grid"><label>Designation<select name="designation" data-searchable @disabled($closed)><option value="">Choose the designation</option>@foreach($lists['designation'] as $x)<option value="{{ $x->id }}" @selected((int) $was('work', 'designation', $p->designation) === (int) $x->id)>{{ $x->name }}</option>@endforeach</select></label></div>
@if(! $p->office && ($p->teaches || $office))@php [$here, $other] = $lists['subject']->partition(fn ($x) => in_array((int) $x->id, $offered, true) || in_array((int) $x->id, $subjects, true)); if ($here->isEmpty()) { [$here, $other] = [$other, $here]; } @endphp
<div data-if="teaches"><h3 class="sr-ask">Subjects taught in this school <small class="muted">Tick all. A class teacher ticks every subject taught to the class.</small></h3>
<div class="sr-picks sr-small">@foreach($here as $x)<label class="sr-pick"><input type="checkbox" name="subjects[]" value="{{ $x->id }}" @checked(in_array((int) $x->id, $subjects, true))><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div>
@if($other->isNotEmpty())<details class="sr-more"><summary>Show {{ $other->count() }} more subjects</summary><div class="sr-picks sr-small">@foreach($other as $x)<label class="sr-pick"><input type="checkbox" name="subjects[]" value="{{ $x->id }}"><span><strong>{{ $x->name }}</strong></span></label>@endforeach</div></details>@endif</div>@endif
</fieldset>@unless($lock('work'))<div class="ba-foot"><span></span><button class="btn btn-success"><x-icon name="check"/>Save</button></div>@endunless</form></section>
</div>

@if($moves)<section class="card" id="move"><div class="ba-title"><span class="ba-badge"><x-icon name="arrow-right"/></span><div><h2>{{ $p->department ? 'Move to another department' : 'Choose the department' }}</h2><p class="muted">The whole record goes along, and the earlier place stays in the history below.</p></div></div>
<form method="post" action="/office-staff/move" class="ll-filter">@csrf<input type="hidden" name="person" value="{{ $p->id }}">
<label>Department<select name="place" required data-searchable><option value="">Choose the department</option>@foreach($moves as [$u, $list])<optgroup label="{{ $u->name }}">@foreach($list as $x)@if((int) $u->id !== (int) $p->unit_id || (int) $x->id !== (int) $p->department_id)<option value="{{ $u->id }}:{{ $x->id }}">{{ $x->name }}{{ count($moves) > 1 ? ' ('.$u->name.')' : '' }}</option>@endif @endforeach</optgroup>@endforeach</select></label>
<label>Reason <small class="muted">(optional)</small><input name="reason" maxlength="150" placeholder="e.g. Redeployment"></label>
<button class="btn" data-confirm="Move {{ $p->name }} to the department you chose?"><x-icon name="check"/>Save</button></form></section>@endif

<section class="card" id="service"><div class="ba-title"><span class="ba-badge"><x-icon name="map-pin"/></span><div><h2>Schools and offices</h2>@if($edit)<p class="muted">{{ $own ? 'Add the schools and offices where you worked before. Your office confirms them.' : 'Earlier places told by the person wait for your confirmation.' }}</p>@endif</div></div>
@php
  $rows = collect($history)->map(fn ($h) => (object) ['place' => $h->name, 'more' => $h->department, 'starts' => $h->starts, 'ends' => $h->current ? null : $h->ends, 'reason' => $h->reason, 'entry' => null])
    ->concat(collect($service)->map(fn ($s) => (object) ['place' => $s->place, 'more' => $s->role, 'starts' => $s->starts, 'ends' => $s->ends, 'reason' => $s->reason, 'entry' => $s]))
    ->sortByDesc('starts')->values();
@endphp
<div class="en-table"><table><thead><tr><th>Place</th><th>From</th><th>To</th><th>Reason</th>@if($edit)<th><span class="sr-only">Actions</span></th>@endif</tr></thead><tbody>
@foreach($rows as $h)<tr><td><strong>{{ $h->place }}</strong>@if($h->more)<br><small>{{ $h->more }}</small>@endif @if($h->entry && ! $h->entry->confirmed_at)<br><x-badge type="warning">Not confirmed yet</x-badge>@endif</td>
<td>{{ $date($h->starts) }}</td><td>{{ $h->ends ? $date($h->ends) : 'Now' }}</td><td>{{ $h->reason }}</td>
@if($edit)<td class="sv-do">@if($h->entry)
  <button type="button" class="btn btn-sm btn-secondary" data-sv-edit="{{ json_encode(['id' => $h->entry->id, 'place' => $h->entry->place, 'role' => $h->entry->role, 'starts' => $h->entry->starts, 'ends' => $h->entry->ends, 'reason' => $h->entry->reason]) }}" aria-label="Change {{ $h->place }}"><x-icon name="pencil"/></button>
  @if($office && ! $h->entry->confirmed_at)<form method="post" action="/staff-service">@csrf<input type="hidden" name="person" value="{{ $p->id }}"><input type="hidden" name="entry" value="{{ $h->entry->id }}"><button class="btn btn-sm" name="do" value="confirm"><x-icon name="check"/>Confirm</button></form>@endif
  @if($office || ! $h->entry->confirmed_at)<form method="post" action="/staff-service">@csrf<input type="hidden" name="person" value="{{ $p->id }}"><input type="hidden" name="entry" value="{{ $h->entry->id }}"><button class="btn btn-sm btn-secondary" name="do" value="remove" data-confirm="Remove {{ $h->place }} from the history?" aria-label="Remove {{ $h->place }}"><x-icon name="trash-2"/></button></form>@endif
@endif</td>@endif</tr>@endforeach</tbody></table></div>
@if($edit)
<button type="button" class="btn btn-secondary sv-new" data-open="sv-dialog" data-sv-new><x-icon name="plus"/>Add an earlier school or office</button>
<dialog id="sv-dialog" class="modal-wide" aria-labelledby="sv-title" @if($errors->hasAny(['place', 'role', 'starts', 'ends', 'reason'])) data-auto-open @endif>
<form method="post" action="/staff-service">@csrf<input type="hidden" name="person" value="{{ $p->id }}"><input type="hidden" name="do" value="{{ old('do') === 'edit' ? 'edit' : 'add' }}"><input type="hidden" name="entry" value="{{ old('entry') }}">
<div class="modal-head"><h2 id="sv-title">{{ old('do') === 'edit' ? 'Change this place' : 'Add an earlier school or office' }}</h2><button type="button" class="icon-btn" data-close aria-label="Close"><x-icon name="x"/></button></div>
<div class="modal-body">@if($errors->hasAny(['place', 'role', 'starts', 'ends', 'reason']))<x-alert type="danger">{{ collect(['place', 'role', 'starts', 'ends', 'reason'])->map(fn ($k) => $errors->first($k))->filter()->first() }}</x-alert>@endif
<div class="sv-form">
<label class="sv-wide">School or office<input name="place" required maxlength="160" list="sv-places" value="{{ old('place') }}" placeholder="e.g. LEA Primary School Keffi"></label>
<label class="sv-wide">Post held <small class="muted">(optional)</small><input name="role" maxlength="120" value="{{ old('role') }}" placeholder="e.g. Class teacher"></label>
<label>From<input type="date" name="starts" required value="{{ old('starts') }}" max="{{ $first }}"></label>
<label>To<input type="date" name="ends" required value="{{ old('ends') }}" max="{{ $first }}"></label>
<label class="sv-wide">Why it ended <small class="muted">(optional)</small><input name="reason" maxlength="150" value="{{ old('reason') }}" placeholder="e.g. Transfer"></label>
</div><p class="muted sv-note">{{ $own ? 'Your office confirms it.' : 'It counts as confirmed by you.' }} A move after {{ $date($first) }} is made by the office, with a transfer.</p></div>
<div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancel</button><button class="btn"><x-icon name="check"/>Save</button></div></form></dialog>
<datalist id="sv-places">@foreach($placeNames as $n)<option value="{{ $n }}">@endforeach</datalist>
@endif
@unless($own)<p class="sr-links"><a href="/registry/staff/{{ $p->id }}">Registry page with documents and teaching history</a>@if($office && $p->unit_kind === 'school')<a href="/staff/transfers?school={{ $p->unit_id }}&q={{ urlencode($p->identifier) }}">Transfer to another school</a>@endif</p>@endunless</section>
<script defer src="/staff.js"></script>
@endsection
