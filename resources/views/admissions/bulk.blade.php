@extends('layout')
@section('title', 'Bulk learner admission')
@section('body')
@php $done = session('admitted'); $lines = collect($errors->messages())->filter(fn ($m, $k) => str_starts_with($k, 'line.')); $session = (int) old('session', $sessions->first()?->id); @endphp
<x-page-header title="Bulk learner admission" :subtitle="$school->name.($school->lgea ? ', '.$school->lgea : '')">
@if($many)<x-button href="/learners/bulk" variant="secondary" icon="school">Change school</x-button>@endif
<x-button href="/learners?unit={{ $school->id }}" variant="secondary" icon="graduation-cap">Learner directory</x-button>
</x-page-header>

@if($done)<section class="ba-done"><span class="ba-done-icon"><x-icon name="circle-check" size="lg"/></span><div><h2>{{ $done['count'] }} {{ Str::plural('learner', $done['count']) }} admitted into {{ $done['class'] }}</h2><p>User IDs: <strong>{{ $done['ids'] }}</strong>. Dates of birth, passports, parents and other details can be added later.</p></div>
<a class="btn btn-secondary" href="/learners?unit={{ $done['unit'] }}&class_id={{ $done['class_id'] }}"><x-icon name="users"/>See the class list</a><a class="btn" href="/learners/logins?school={{ $done['unit'] }}&class={{ $done['class_id'] }}"><x-icon name="key-round"/>Logins and cards</a></section>@endif

@if($sessions->isEmpty())
<x-card><x-empty icon="calendar" title="No session is open for admission">Learners are admitted into a session that has begun and is not closed. {{ $canCalendar ? 'Open one under Sessions & terms.' : 'Ask headquarters to open the session.' }}</x-empty>
@if($canCalendar)<p class="center"><x-button href="/standards/calendar" icon="calendar">Sessions &amp; terms</x-button></p>@endif</x-card>
@elseif($classes->isEmpty())
<x-card><x-empty icon="presentation" title="This school has no class levels">Set the school type in the school profile first.</x-empty></x-card>
@else
<form method="post" action="/learners/bulk" enctype="multipart/form-data" id="bulk-admission" data-limit="{{ $limit }}" data-pages="{{ $pages }}">@csrf
<input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="rows" value="{{ old('rows') }}"><input type="hidden" name="scanned" value="{{ old('scanned', 0) }}">

<section class="card">
<div class="ba-title"><span class="ba-badge"><x-icon name="graduation-cap"/></span><h2>Target session and class</h2></div>
<p class="muted">All learners below will be admitted into this session and class. User IDs and passwords are made automatically; the next user ID is <strong>{{ $nextId }}</strong>.</p>
<div class="ba-target">
<label><span><x-icon name="calendar"/>Academic session <b>*</b></span><select name="session" id="ba-session" required data-plain>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected($session === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></label>
<label><span><x-icon name="school"/>Class <b>*</b></span><select name="class" id="ba-class" required data-plain data-filter-by="ba-session"><option value="">Choose class</option>
@foreach($classes as $c)<option value="{{ $c->value }}" data-parent="{{ $c->session }}" data-name="{{ $c->label }}" data-learners="{{ $c->learners }}" data-arms="{{ json_encode($c->arms) }}" @selected($session === (int) $c->session && old('class') === $c->value)>{{ $c->label }}{{ $c->arms ? ' ('.count($c->arms).' '.Str::plural('arm', count($c->arms)).')' : ($c->learners ? ' ('.$c->learners.' '.Str::plural('learner', $c->learners).')' : '') }}</option>@endforeach</select></label>
<label id="ba-arm" hidden><span><x-icon name="layers"/>Arm <b>*</b></span><select name="arm" data-plain disabled data-old="{{ old('arm') }}"><option value="">Choose arm</option></select></label>
</div>
<p class="ba-note" id="ba-no-arms" hidden>This class has no arms, so learners go straight into <strong></strong>. @if($canArms)<a href="/class-arms?school={{ $school->id }}">Register its arms</a> first if it has any.@else If it has any, register them first under Classes and arms.@endif</p>
<p class="ba-full" id="ba-full" hidden><x-icon name="info"/><span><strong></strong> already has learners. Excel and photo lists are closed for it, so nobody is admitted twice. Type new learners in the table.</span></p>
</section>

<section class="card">
<div class="ba-title"><span class="ba-badge"><x-icon name="users-round"/></span><h2>How do you want to add the learners?</h2></div>
<div class="ba-ways" role="group" aria-label="Way of adding learners">
<button type="button" class="ba-way bh-blue on" data-way="typed" aria-pressed="true"><span class="bh-icon"><x-icon name="pencil-line" size="lg"/></span><span><strong>Type or paste</strong>Fill the table, or paste from Excel or Google Sheets</span></button>
<button type="button" class="ba-way bh-green" data-way="excel" aria-pressed="false"><span class="bh-icon"><x-icon name="file-spreadsheet" size="lg"/></span><span><strong>Upload Excel</strong>Download the template, fill it and upload it</span></button>
<button type="button" class="ba-way bh-purple" data-way="scan" aria-pressed="false"><span class="bh-icon"><x-icon name="sparkles" size="lg"/></span><span><strong>Scan a paper list with AI</strong>Write the names on our sheet and take a photo</span></button>
</div>

<div class="ba-panel" data-panel="excel" hidden><ol class="ba-steps">
<li><div><strong>Download the template</strong><p>Choose the class above first and its name is printed on the sheet.</p><a class="btn btn-secondary" href="/learners/bulk/template?school={{ $school->id }}" data-template><x-icon name="download"/>Excel template</a></div></li>
<li><div><strong>Fill one learner on each line</strong><p>First name, middle name, surname, gender and religion. Gender and religion are chosen from a list.</p></div></li>
<li><div><strong>Upload it and the class is admitted</strong><p>If a line has a mistake, nothing is saved and you are told which line to correct.</p>
<label class="ba-drop"><x-icon name="upload" size="lg"/><span data-file-name>Choose the completed Excel file</span><input type="file" name="file" accept=".xlsx"></label>
<button class="btn btn-success" name="method" value="excel" data-needs-file disabled><x-icon name="check"/>Upload and admit</button></div></li></ol></div>

<div class="ba-panel" data-panel="scan" hidden><ol class="ba-steps">
<li><div><strong>Print the writing sheet</strong><p>It shows where to write the first name, middle name, surname, gender and religion. Each page takes {{ App\BulkAdmission::PAPER_LINES }} learners.</p>
<label>Learners in the class<select id="ba-size" data-plain>@foreach(collect([20, 40, 60, 80, 100, 150, 200, 300, 400])->filter(fn ($n) => $n < $limit)->push($limit) as $n)<option value="{{ $n }}" @selected($n === $limit)>Up to {{ $n }} ({{ $p = (int) ceil($n / App\BulkAdmission::PAPER_LINES) }} {{ Str::plural('page', $p) }})</option>@endforeach</select></label>
<a class="btn btn-secondary" href="/learners/bulk/sheet?school={{ $school->id }}" data-template><x-icon name="printer"/>Writing sheet (PDF)</a></div></li>
<li><div><strong>Write the names clearly</strong><p>Use capital letters and a dark pen, one learner on each line.</p></div></li>
<li><div><strong>Take a photo of each page</strong><p>Lay the page flat in good light, with all four corners in view. The AI fills the table for you to check before you admit.</p>
@if($ai)<label class="ba-drop"><x-icon name="upload" size="lg"/><span data-file-name>Take or choose photos (up to {{ $pages }} pages)</span><input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photos></label>
<button type="button" class="btn" data-scan disabled><x-icon name="sparkles"/>Read the names</button>
<p class="ba-progress" role="status" data-scan-status hidden></p>
<p class="muted">The photo is sent to {{ config("ai.providers.$ai->code.label") }} to be read. The portal does not keep it.</p>
@else<x-alert type="warning">No AI service is switched on yet. @if($canAi)<a href="/configuration/ai">Open AI settings</a>@else Type the names or use Excel for now.@endif</x-alert>@endif</div></li></ol></div>
</section>

@if($lines->isNotEmpty() || $errors->has('same_names'))<section class="card ba-errors" role="alert"><h2><x-icon name="triangle-alert"/>Nothing has been saved yet. Please check {{ $lines->count() }} {{ Str::plural('line', $lines->count()) }}</h2>
<ul>@foreach($lines->take(15) as $m)<li>{{ $m[0] }}</li>@endforeach</ul>@if($lines->count() > 15)<p>And {{ $lines->count() - 15 }} more.</p>@endif
@if($errors->has('same_names'))<label class="check"><input type="checkbox" name="same_names" value="1"> These are different learners who have the same names</label>@endif</section>@endif

<section class="card" id="ba-entry" data-bad="{{ $lines->keys()->map(fn ($k) => (int) substr($k, 5))->toJson() }}">
<div class="ba-title"><span class="ba-badge"><x-icon name="clipboard-list"/></span><h2>Learner data entry</h2></div>
<p class="ba-tip"><x-icon name="pencil"/><span><strong>Excel and Google Sheets paste works.</strong> Copy the columns in order (<em>first name, middle name, surname, gender, religion</em>) and paste in the table. Use <kbd>Tab</kbd> to move between cells and <kbd>Enter</kbd> to go to the next line. Blank lines are ignored.</span></p>
<div class="ba-counts"><span class="ba-filled">Filled: <b data-count="filled">0</b></span><span>Empty: <b data-count="empty">0</b></span><span class="ba-total">Total rows: <b data-count="total">0</b></span><span class="ba-check" data-check-note hidden>To check: <b data-count="check">0</b></span></div>
<div class="ba-tools"><button type="button" class="btn btn-secondary btn-sm" data-add-rows="10"><x-icon name="plus"/>10 rows</button><button type="button" class="btn btn-secondary btn-sm" data-add-rows="20"><x-icon name="plus"/>20 rows</button>
<button type="button" class="btn btn-secondary btn-sm" data-clear-empty><x-icon name="x"/>Clear empty</button><button type="button" class="btn btn-danger-outline btn-sm" data-reset-rows data-message="Remove everything typed in the table?"><x-icon name="trash-2"/>Reset all</button></div>
<div class="ba-table"><table><thead><tr><th>#</th><th>First name <b>*</b></th><th>Middle name</th><th>Surname <b>*</b></th><th>Gender <b>*</b></th><th>Religion</th><th><span class="sr-only">Remove</span></th></tr></thead><tbody id="ba-rows"></tbody></table></div>
<div class="ba-foot"><span class="muted"><strong data-count="filled">0</strong> ready to admit</span><button class="btn btn-success" name="method" value="typed" data-admit disabled><x-icon name="user-plus"/>Admit learners</button></div>
</section>
</form>
<template id="ba-row"><tr><td class="ba-no"></td>
<td data-label="First name"><input data-f="first_name" maxlength="60" autocomplete="off" placeholder="First name" aria-label="First name"></td>
<td data-label="Middle name"><input data-f="middle_name" maxlength="60" autocomplete="off" placeholder="Optional" aria-label="Middle name"></td>
<td data-label="Surname"><input data-f="surname" maxlength="60" autocomplete="off" placeholder="Surname" aria-label="Surname"></td>
<td data-label="Gender"><select data-f="gender" data-plain aria-label="Gender"><option value="">Sex</option>@foreach($genders as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></td>
<td data-label="Religion"><select data-f="religion" data-plain aria-label="Religion"><option value="">&ndash;</option>@foreach($religions as $o)<option value="{{ $o->code }}">{{ $o->name }}</option>@endforeach</select></td>
<td><button type="button" class="icon-btn" data-remove-row aria-label="Remove this line" title="Remove"><x-icon name="x"/></button></td></tr></template>
<noscript><x-alert type="warning">This page needs JavaScript. Use the Excel template on a device that has it.</x-alert></noscript>
<script defer src="/admission.js"></script>
@endif
@endsection
