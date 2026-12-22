@extends('layout')
@section('title', $office ? 'Add management staff' : 'Bulk staff onboarding')
@section('body')
@php $done = session('onboarded'); $lines = collect($errors->messages())->filter(fn ($m, $k) => str_starts_with($k, 'line.')); $work = old('work', $works->firstWhere('eligible', 1)?->code); @endphp
<x-page-header :title="$office ? 'Add management staff' : 'Bulk staff onboarding'" :subtitle="$school->name.($school->lgea ? ', '.$school->lgea : '')">
@if($many)<x-button :href="$page" variant="secondary" :icon="$office ? 'building-2' : 'school'">Change {{ $office ? 'office' : 'school' }}</x-button>@endif
<x-button :href="$office ? '/office-staff?office='.$school->id : '/staff?unit='.$school->id" variant="secondary" icon="users">{{ $office ? 'Management staff' : 'Staff directory' }}</x-button>
</x-page-header>

@if($done)<section class="ba-done"><span class="ba-done-icon"><x-icon name="circle-check" size="lg"/></span><div><h2>{{ $done['count'] }} staff added to {{ $done['school'] }}</h2><p>User IDs: <strong>{{ $done['ids'] }}</strong>. Print the login cards and share them. Each person then signs in and fills in <strong>My record</strong>.</p></div>
<a class="btn btn-secondary" href="/staff/logins?school={{ $school->id }}"><x-icon name="key-round"/>See the logins</a><a class="btn" href="/staff/logins/cards?school={{ $school->id }}&from={{ $done['from'] }}"><x-icon name="printer"/>Print their login cards</a></section>@endif

<form method="post" action="{{ $page }}" enctype="multipart/form-data" id="bulk-admission" data-limit="{{ $limit }}" data-pages="{{ $pages }}" data-fields="{{ implode(',', $office ? App\OfficeStaff::FIELDS : App\BulkStaff::FIELDS) }}" data-people="staff" data-save="Add staff">@csrf
<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="rows" value="{{ old('rows') }}"><input type="hidden" name="scanned" value="{{ old('scanned', 0) }}">

<section class="card">
<div class="ba-title"><span class="ba-badge"><x-icon name="users"/></span><h2>{{ $office ? 'Which department?' : 'Who is on this list?' }}</h2></div>
<p class="muted">Only basic details are needed now. User IDs and passwords are made automatically; the next user ID is <strong>{{ $nextId }}</strong>.</p>
@if($office)<div class="grid"><label>Department at {{ $school->name }}<select name="department" required data-searchable><option value="">Choose the department</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) old('department', $department) === (int) $d->id)>{{ $d->name }}</option>@endforeach</select></label></div>
<p class="muted">Everybody on this list goes into this department. Add each department as a list of its own.</p>
@else<div class="sr-picks" role="radiogroup" aria-label="Category of staff">@foreach($works as $w)<label class="sr-pick"><input type="radio" name="work" value="{{ $w->code }}" required @checked($work === $w->code)><span><x-icon :name="$w->eligible ? 'presentation' : 'briefcase'"/><strong>{{ $w->name }} staff</strong></span></label>@endforeach</div>@endif
@error('work')<p class="sr-error">{{ $message }}</p>@enderror
</section>

<section class="card">
<div class="ba-title"><span class="ba-badge"><x-icon name="users-round"/></span><h2>How do you want to add them?</h2></div>
<div class="ba-ways" role="group" aria-label="Way of adding staff">
<button type="button" class="ba-way bh-blue on" data-way="typed" aria-pressed="true"><span class="bh-icon"><x-icon name="pencil-line" size="lg"/></span><span><strong>Type or paste</strong>Fill the table, or paste from Excel or Google Sheets</span></button>
<button type="button" class="ba-way bh-green" data-way="excel" aria-pressed="false"><span class="bh-icon"><x-icon name="file-spreadsheet" size="lg"/></span><span><strong>Upload Excel</strong>Download the template, fill it and upload it</span></button>
<button type="button" class="ba-way bh-purple" data-way="scan" aria-pressed="false"><span class="bh-icon"><x-icon name="sparkles" size="lg"/></span><span><strong>Scan a paper list with AI</strong>Write the names on our sheet and take a photo</span></button>
</div>

<div class="ba-panel" data-panel="excel" hidden><ol class="ba-steps">
<li><div><strong>Download the template</strong><p>It has the name of the {{ $office ? 'office' : 'school' }} on it.</p><a class="btn btn-secondary" href="{{ $page }}/template?school={{ $school->id }}" data-template><x-icon name="download"/>Excel template</a></div></li>
<li><div><strong>Fill one person on each line</strong><p>First name, middle name, surname, gender, religion, date of birth{{ $office ? ' and designation' : '' }}. Write the date as day/month/year, like 05/11/1984.</p></div></li>
<li><div><strong>Upload it and the staff are added</strong><p>If a line has a mistake, nothing is saved and you are told which line to correct.</p>
<label class="ba-drop"><x-icon name="upload" size="lg"/><span data-file-name>Choose the completed Excel file</span><input type="file" name="file" accept=".xlsx"></label>
<button class="btn btn-success" name="method" value="excel" data-needs-file disabled><x-icon name="check"/>Upload and add</button></div></li></ol></div>

<div class="ba-panel" data-panel="scan" hidden><ol class="ba-steps">
<li><div><strong>Print the writing sheet</strong><p>Each page takes {{ App\BulkStaff::PAPER_LINES }} people.</p>
<label>Number of staff<select id="ba-size" data-plain>@foreach(collect([20, 40, 60, 80, 100])->filter(fn ($n) => $n < $limit)->push($limit) as $n)<option value="{{ $n }}">Up to {{ $n }} ({{ $p = (int) ceil($n / App\BulkStaff::PAPER_LINES) }} {{ Str::plural('page', $p) }})</option>@endforeach</select></label>
<a class="btn btn-secondary" href="{{ $page }}/sheet?school={{ $school->id }}" data-template><x-icon name="printer"/>Writing sheet (PDF)</a></div></li>
<li><div><strong>Write clearly</strong><p>Use capital letters and a dark pen, one person on each line.</p></div></li>
<li><div><strong>Take a photo of each page</strong><p>Lay the page flat in good light, with all four corners in view. The AI fills the table for you to check before you add them.</p>
@if($ai)<label class="ba-drop"><x-icon name="upload" size="lg"/><span data-file-name>Take or choose photos (up to {{ $pages }} pages)</span><input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photos></label>
<button type="button" class="btn" data-scan disabled><x-icon name="sparkles"/>Read the names</button>
<p class="ba-progress" role="status" data-scan-status hidden></p>
<p class="muted">The photo is sent to {{ config("ai.providers.$ai->code.label") }} to be read. The portal does not keep it.</p>
@else<x-alert type="warning">No AI service is switched on yet. @if($canAi)<a href="/configuration/ai">Open AI settings</a>@else Type the names or use Excel for now.@endif</x-alert>@endif</div></li></ol></div>
</section>

@if($lines->isNotEmpty())<section class="card ba-errors" role="alert"><h2><x-icon name="triangle-alert"/>Nothing has been saved yet. Please check {{ $lines->count() }} {{ Str::plural('line', $lines->count()) }}</h2>
<ul>@foreach($lines->take(15) as $m)<li>{{ $m[0] }}</li>@endforeach</ul>@if($lines->count() > 15)<p>And {{ $lines->count() - 15 }} more.</p>@endif
@if($errors->has('same_names'))<label class="check"><input type="checkbox" name="same_names" value="1"> These are different people</label>@endif</section>@endif

<section class="card" id="ba-entry" data-bad="{{ $lines->keys()->map(fn ($k) => (int) substr($k, 5))->toJson() }}">
<div class="ba-title"><span class="ba-badge"><x-icon name="clipboard-list"/></span><h2>Staff data entry</h2></div>
<p class="ba-tip"><x-icon name="pencil"/><span><strong>Excel and Google Sheets paste works.</strong> Copy the columns in order (<em>first name, middle name, surname, gender, religion, date of birth{{ $office ? ', designation' : '' }}</em>) and paste in the table. Type the date as day/month/year; 05111984 becomes 05/11/1984. Blank lines are ignored.</span></p>
<div class="ba-counts"><span class="ba-filled">Filled: <b data-count="filled">0</b></span><span>Empty: <b data-count="empty">0</b></span><span class="ba-total">Total rows: <b data-count="total">0</b></span><span class="ba-check" data-check-note hidden>To check: <b data-count="check">0</b></span></div>
<div class="ba-tools"><button type="button" class="btn btn-secondary btn-sm" data-add-rows="10"><x-icon name="plus"/>10 rows</button><button type="button" class="btn btn-secondary btn-sm" data-add-rows="20"><x-icon name="plus"/>20 rows</button>
<button type="button" class="btn btn-secondary btn-sm" data-clear-empty><x-icon name="x"/>Clear empty</button><button type="button" class="btn btn-danger-outline btn-sm" data-reset-rows data-message="Remove everything typed in the table?"><x-icon name="trash-2"/>Reset all</button></div>
<div class="ba-table"><table><thead><tr><th>#</th><th>First name <b>*</b></th><th>Middle name</th><th>Surname <b>*</b></th><th>Gender <b>*</b></th><th>Religion</th><th>Date of birth <b>*</b></th>@if($office)<th>Designation</th>@endif<th><span class="sr-only">Remove</span></th></tr></thead><tbody id="ba-rows"></tbody></table></div>
<div class="ba-foot"><span class="muted"><strong data-count="filled">0</strong> ready to add</span><button class="btn btn-success" name="method" value="typed" data-admit disabled><x-icon name="user-plus"/>Add staff</button></div>
</section>
</form>
<template id="ba-row"><tr><td class="ba-no"></td>
<td data-label="First name"><input data-f="first_name" maxlength="60" autocomplete="off" placeholder="First name" aria-label="First name"></td>
<td data-label="Middle name"><input data-f="middle_name" maxlength="60" autocomplete="off" placeholder="Optional" aria-label="Middle name"></td>
<td data-label="Surname"><input data-f="surname" maxlength="60" autocomplete="off" placeholder="Surname" aria-label="Surname"></td>
<td data-label="Gender"><select data-f="gender" data-plain aria-label="Gender"><option value="">Sex</option>@foreach($genders as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></td>
<td data-label="Religion"><select data-f="religion" data-plain aria-label="Religion"><option value="">&ndash;</option>@foreach($religions as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></td>
<td data-label="Date of birth"><input data-f="birth" maxlength="20" inputmode="numeric" autocomplete="off" placeholder="dd/mm/yyyy" aria-label="Date of birth, day month year"></td>
@if($office)<td data-label="Designation"><select data-f="designation" data-plain aria-label="Designation"><option value="">Later</option>@foreach($designations as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></td>@endif
<td><button type="button" class="icon-btn" data-remove-row aria-label="Remove this line" title="Remove"><x-icon name="x"/></button></td></tr></template>
<noscript><x-alert type="warning">This page needs JavaScript. Use the Excel template on a device that has it.</x-alert></noscript>
<script defer src="/admission.js"></script>
@endsection
