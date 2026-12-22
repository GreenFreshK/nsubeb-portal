@extends('layout')
@section('title','Card designs')
@section('body')
@include('education.nav')
<h1>Card designs</h1>
<p>Designs are versioned. Publishing a new version replaces the previous one for new cards only. Cards already issued keep the version they were printed with. A design published at a higher level applies to every unit below unless a unit publishes its own design with the same code.</p>
<form class="card row"><label>Publishing unit<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label><button>Open</button></form>
@php $b = $copy ? json_decode($copy->body, true) : ['kind'=>'staff','prefix'=>'NSB-S','validity_days'=>730,'fields'=>['name','identifier','unit','designation'],'colour'=>'#086046','accent'=>'#ccaa56','heading'=>'Nasarawa SUBEB','subheading'=>'Staff identity card','back_text'=>'If found, return to the nearest SUBEB office.','signatory'=>'Executive Chairman','photo_document'=>'document-passport']; @endphp
<details class="card" @if($copy) open @endif><summary>{{ $copy ? 'New version of '.$copy->code : 'New design' }}</summary>
<form method="post">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><div class="grid">
<label>Stable code<input name="code" required pattern="[a-z][a-z0-9-]{1,40}" value="{{ $copy->code ?? '' }}"></label>
<label>Title<input name="title" required maxlength="120" value="{{ $copy->title ?? '' }}"></label>
<label>Holder<select name="kind"><option value="staff">Staff</option><option value="learner" @selected($b['kind']==='learner')>Learner</option></select></label>
<label>Card number prefix<input name="prefix" required pattern="[A-Z][A-Z0-9-]{1,11}" value="{{ $b['prefix'] }}"></label>
<label>Validity in days<input type="number" name="validity_days" min="30" max="3650" value="{{ $b['validity_days'] }}"></label>
<label>Effective from<input type="date" name="effective" value="{{ today()->toDateString() }}"></label>
<label>Heading<input name="heading" maxlength="60" required value="{{ $b['heading'] }}"></label>
<label>Subheading<input name="subheading" maxlength="80" value="{{ $b['subheading'] ?? '' }}"></label>
<label>Main colour<input type="color" name="colour" value="{{ $b['colour'] }}"></label>
<label>Accent colour<input type="color" name="accent" value="{{ $b['accent'] }}"></label>
<label>Photo document<select name="photo_document"><option value="">No photo</option>@foreach($documents as $d)<option value="{{ $d->code }}" @selected(($b['photo_document'] ?? null)===$d->code)>{{ $d->name }}</option>@endforeach</select></label>
<label>Signatory label<input name="signatory" maxlength="60" value="{{ $b['signatory'] ?? '' }}"></label></div>
<fieldset><legend>Printed fields, in order (up to 8)</legend>@foreach(App\Cards::FIELDS as $k => $label)<label><input type="checkbox" name="fields[]" value="{{ $k }}" @checked(in_array($k, $b['fields']))> {{ $label }}</label>@endforeach</fieldset>
<label>Back of card text<input name="back_text" maxlength="300" value="{{ $b['back_text'] ?? '' }}"></label>
<button>Save draft</button></form></details>
<section class="card"><h2>Available here</h2>@forelse($inherited as $d)<p>{{ $d->title }} / {{ $d->code }} v{{ $d->version }} / from unit {{ $d->unit_id }} / effective {{ $d->effective }}</p>@empty<p>No published design applies to this unit yet.</p>@endforelse</section>
<table><thead><tr><th>Code</th><th>Version</th><th>Title</th><th>State</th><th>Effective</th><th>Actions</th></tr></thead><tbody>
@foreach($versions as $v)<tr><td>{{ $v->code }}</td><td>{{ $v->version }}</td><td>{{ $v->title }}</td><td>{{ $v->state }}</td><td>{{ $v->effective }}</td>
<td><form method="post" class="inline">@csrf<input type="hidden" name="unit" value="{{ $unit }}"><input type="hidden" name="id" value="{{ $v->id }}">@if($v->state==='draft')<button name="action" value="publish">Publish</button>@endif @if(in_array($v->state,['draft','published']))<button class="quiet" name="action" value="archive">Archive</button>@endif</form>
<a href="/cards/designs?unit={{ $unit }}&copy={{ $v->id }}">New version</a></td></tr>@endforeach</tbody></table>
@endsection
