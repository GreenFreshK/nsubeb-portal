@extends('layout')
@section('title', 'Graduates')
@section('body')
@php $link = fn (array $more) => '/graduates?'.http_build_query(array_filter($more + $f)); $pills = ['next' => 'pill-open', 'waiting' => 'pill-planned', 'complete' => 'pill-open']; $was = old('action'); @endphp
<x-page-header title="Graduates" subtitle="Learners who finished Primary 6 or JSS 3, their certificates and where they went next.">
@if($design)<x-button href="/certificate-design" variant="secondary" icon="pencil">Certificate design</x-button>@endif
<x-button href="/verify" variant="secondary" icon="search">Check a certificate</x-button>
</x-page-header>
@if($errors->any() && $was !== 'cancel')<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif

<x-card><form method="get" class="ll-filter">
@if($schools->count() > 1)<label>School<select name="school" data-searchable><option value="">All schools</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected((int) ($f['school'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>@endif
<label>Session<select name="session" data-plain><option value="">All sessions</option>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected((int) ($f['session'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label>Class finished<select name="level" data-plain><option value="">All</option>@foreach($levels as $l)<option value="{{ $l->id }}" @selected((int) ($f['level'] ?? 0) === (int) $l->id)>{{ $l->name }}</option>@endforeach</select></label>
<label>Name, ID or certificate number<input name="q" type="search" maxlength="80" value="{{ $f['q'] ?? '' }}"></label>
@if($f['state'] ?? null)<input type="hidden" name="state" value="{{ $f['state'] }}">@endif
<button class="btn"><x-icon name="search"/>Show</button></form></x-card>

<section class="en-figures" aria-label="Graduates">
<a class="en-figure gr-tile {{ empty($f['state']) ? 'is-on' : '' }}" href="{{ $link(['state' => '']) }}"><span>All graduates</span><strong>{{ number_format($counts->total) }}</strong></a>
@foreach(App\Certificates::STATES as $k => $label)<a class="en-figure gr-tile {{ ($f['state'] ?? '') === $k ? 'is-on' : '' }}" href="{{ $link(['state' => $k]) }}"><span>{{ $label }}</span><strong>{{ number_format($counts->$k) }}</strong></a>@endforeach
</section>

@if($counts->missing)<form method="post" action="/graduates" class="card gr-missing">@csrf<input type="hidden" name="action" value="missing">@foreach($f as $k => $v)@if($v !== null)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
<p><strong>{{ number_format($counts->missing) }} {{ Str::plural('graduate', $counts->missing) }} without a certificate.</strong> They graduated before certificates were switched on.</p><button class="btn"><x-icon name="graduation-cap"/>Make their certificates</button></form>@endif

@if($rows->isEmpty())<x-card><x-empty icon="graduation-cap" title="No graduates here yet">Open Promotion, choose Primary 6 or JSS 3, select the learners and mark them as graduated.</x-empty></x-card>
@else
<form method="get" action="/certificates/pdf" id="gr-print">
<section class="card"><div class="en-table"><table class="gr-table"><thead><tr><th><input type="checkbox" data-check-all="certs" aria-label="Select all"></th><th>Graduate</th><th>School</th><th>Finished</th><th>Now</th><th>Certificate</th><th class="right"><span class="sr-only">Actions</span></th></tr></thead><tbody>
@foreach($rows as $g)<tr><td>@if($g->paper === 'valid')<input type="checkbox" name="ids[]" value="{{ $g->certificate }}" data-check-group="certs" aria-label="{{ $g->first_name }} {{ $g->surname }}">@endif</td>
<td><strong>{{ $g->surname }}, {{ $g->first_name }} {{ $g->middle_name }}</strong><br><small class="muted gr-keep">{{ $g->identifier }}</small></td><td>{{ $g->school }}<br><small class="muted">{{ $g->lgea }}</small></td><td class="gr-keep">{{ $g->level }}<br><small class="muted">{{ $g->session }}</small></td>
<td><span class="pill {{ $pills[$g->step] }}">{{ $g->step === 'next' ? ($g->now_in ? 'In '.$g->now_in : 'Went on') : App\Certificates::STATES[$g->step] }}</span></td>
<td>@if($g->paper === 'valid')<a class="gr-keep" href="/certificates/{{ $g->certificate }}">{{ $g->number }}</a>@elseif($g->paper === 'cancelled')<span class="pm-tag pm-dropout">Cancelled</span><br><small class="muted">{{ $g->reason }}</small>@else<span class="muted">None yet</span>@endif</td>
<td class="right">@if($g->certificate)<span class="row-actions">@if($g->paper === 'valid' || $cancel)<button type="submit" class="btn btn-secondary btn-sm" form="gr-do" name="id" value="{{ $g->certificate }}" data-confirm="{{ $g->paper === 'valid' ? 'Make a new certificate for '.$g->first_name.' '.$g->surname.' with the details as they are now? The old one will no longer be valid.' : 'Give '.$g->first_name.' '.$g->surname.' a certificate again?' }}"><x-icon name="rotate-ccw"/>{{ $g->paper === 'valid' ? 'Replace' : 'Give again' }}</button>@endif
@if($cancel && $g->paper === 'valid')<button type="button" class="btn btn-danger-outline btn-sm" data-open="gr-cancel-{{ $g->certificate }}"><x-icon name="x"/>Cancel</button>@endif</span>@endif</td></tr>@endforeach
</tbody></table></div><x-pagination :rows="$rows"/></section>
<div class="pm-bar" data-check-bar="certs" hidden><strong><span data-check-count="certs">0</span> selected</strong><button class="btn btn-success"><x-icon name="printer"/>Download certificates (PDF)</button></div>
</form>
<form method="post" action="/graduates" id="gr-do">@csrf<input type="hidden" name="action" value="replace"></form>
@if($cancel)@foreach($rows->where('paper', 'valid') as $g)<x-modal id="gr-cancel-{{ $g->certificate }}" title="Cancel a certificate" :data-auto-open="$was === 'cancel' && (int) old('id') === (int) $g->certificate">
@if($was === 'cancel' && $errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="/graduates">@csrf<input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="{{ $g->certificate }}"><p><strong>{{ $g->first_name }} {{ $g->surname }}</strong>, {{ $g->number }}. Anybody who checks this certificate will see that it was cancelled.</p>
<label>Why?<input name="reason" maxlength="200" required value="{{ $was === 'cancel' ? old('reason') : '' }}"></label>
<div class="bh-foot"><button type="button" class="btn btn-secondary" data-close>Keep it</button><button class="btn btn-danger"><x-icon name="x"/>Cancel the certificate</button></div></form></x-modal>@endforeach @endif
@endif
@endsection
