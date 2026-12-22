@extends('layout')
@section('title', $title)
@section('body')
@include('standards.nav')
<x-card title="Academic sessions & terms">
<x-slot:actions><x-modal-button variant="primary" size="" label="New session" title="New academic session"><p class="muted">A session has only a name, for example 2027/2028. After creating it, add its First, Second and Third Term.</p>
<form method="post">@csrf<input type="hidden" name="action" value="session"><div class="grid">
<label>Session name<input name="name" required placeholder="2027/2028" pattern="\d{4}/\d{4}" title="Two consecutive years, for example 2027/2028"></label></div>
<button>Create session (planned)</button></form></x-modal-button></x-slot:actions>
<p class="muted">Status runs planned → open → closed. One session and one term are current. Closing a session closes its terms; closing and reopening need a reason, are audited and are not possible while impersonating.</p>
@if($sessions->isEmpty())<x-empty icon="calendar" title="No academic sessions yet">Use New session to create the first one.</x-empty>@endif
<ol class="timeline">
@foreach($sessions as $s)@php $st = App\AcademicCalendar::status($s); $byPos = collect($terms[$s->id] ?? [])->keyBy('position'); @endphp
<li class="is-{{ $st }} @if($s->eligible) is-current @endif"><section class="session-block">
<div class="session-head"><div class="timeline-head"><h3>{{ $s->name }}</h3><span class="pill pill-{{ $st }}">{{ ucfirst($st) }}</span>@if($s->eligible)<span class="pill pill-current">Current session</span>@endif</div>
<div class="page-actions">@include('standards._status', ['row' => $s, 'bare' => true])
@php $why = App\AcademicCalendar::deleteBlockers($s); @endphp
<x-modal-button label="Delete" variant="danger" title="Delete {{ $s->name }}">@if($why)<p>{{ $s->name }} cannot be deleted because it has records:</p><ul>@foreach($why as $w)<li>{{ $w }}</li>@endforeach</ul>
@else<form method="post">@csrf<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="{{ $s->id }}"><p>Delete only {{ $s->name }} and its terms. Nothing else is deleted. The audit trail keeps a copy.@if($s->eligible) It is the current session, so afterwards no session is current until you make another one current.@endif</p>
<button class="danger">Delete session</button></form>@endif</x-modal-button></div></div>
<div class="term-list">
@foreach(App\AcademicCalendar::TERM_NAMES as $pos => $termName)@php $t = $byPos[$pos] ?? null; @endphp
@if($t)@php $ts = App\AcademicCalendar::status($t); @endphp
<div class="term-card"><div class="timeline-head"><strong>{{ $t->name }}</strong><span class="pill pill-{{ $ts }}">{{ ucfirst($ts) }}</span>@if($t->eligible)<span class="pill pill-current">Current term</span>@endif</div>
<dl><dt>Vacation</dt><dd>{{ $t->vacation ?? '-' }}</dd><dt>Next term resumes</dt><dd>{{ $t->resumption ?? 'Not set yet' }}</dd>
<dt>Times school opened</dt><dd>@if($t->days !== null){{ $t->days }}@elseif($t->starts){{ App\AcademicCalendar::workingDays($t, $hq) }} <span class="muted">(computed)</span>@else<span class="muted">Not entered</span>@endif</dd></dl>
<div class="term-actions">@if($ts !== 'closed')<x-modal-button label="Edit" title="Edit {{ $t->name }}, {{ $s->name }}">@include('standards._term', ['t' => $t, 's' => $s])</x-modal-button>@endif
@include('standards._status', ['row' => $t, 'bare' => true])</div>
</div>
@else
<div class="term-card is-empty"><strong>{{ $termName }}</strong><span class="muted">Not added yet</span>
@if($st !== 'closed')<div class="term-actions"><x-modal-button variant="primary" label="Add {{ $termName }}" title="Add {{ $termName }} to {{ $s->name }}">@include('standards._term', ['t' => null, 's' => $s, 'pos' => $pos])</x-modal-button></div>@endif</div>
@endif
@endforeach
</div></section></li>
@endforeach
</ol>
@if($sessions->total())<div class="table-foot"><span>Showing {{ $sessions->firstItem() }} to {{ $sessions->lastItem() }} of {{ number_format($sessions->total()) }} session(s), newest first</span><x-pagination :rows="$sessions"/></div>@endif
</x-card>

@if($checklist)
@php $groups = collect($checklist->rows)->groupBy('_section'); $outstanding = count($checklist->rows); $icons = ['results' => 'clipboard-check', 'registers' => 'calendar-check', 'transfers' => 'users', 'promotions' => 'trending-up', 'subjects' => 'book-open']; $colors = ['results' => 'purple', 'registers' => 'orange', 'transfers' => 'blue', 'promotions' => 'orange', 'subjects' => 'green']; @endphp
<x-card title="Pre-close checklist" id="checklist">
<x-slot:actions>@if($canExport)<x-export-buttons :query="['check' => $checking]"/>@endif<x-button size="sm" variant="secondary" :href="'/standards/calendar'.($sessions->currentPage() > 1 ? '?page='.$sessions->currentPage() : '')">Close checklist</x-button></x-slot:actions>
<div class="subject-hero checklist-hero"><div><h3>{{ $checklist->filters['Period'] }}</h3><span class="muted">Status {{ $checklist->filters['Status'] }} · Generated {{ $checklist->stamp() }} by {{ $checklist->by() }} · Fingerprint {{ $checklist->fingerprint }}</span></div>
@if($outstanding)<span class="pill pill-planned"><x-icon name="triangle-alert"/> {{ $outstanding }} item(s) need attention</span>@else<span class="pill pill-open"><x-icon name="circle-check"/> All clear</span>@endif</div>
<p class="muted">Review before closing. Closing is still possible; when you close, you confirm that HQ has reviewed these items. Download the checklist to share it with LGEAs and schools.</p>
<div class="stats">@foreach(App\Reports\ChecklistReport::SECTIONS as $key => [$label])<x-stat :label="$label" :value="($groups[$key] ?? collect())->count()" :icon="$icons[$key]" :color="($groups[$key] ?? collect())->isEmpty() ? 'green' : $colors[$key]" sub="school(s)"/>@endforeach</div>
@foreach(App\Reports\ChecklistReport::SECTIONS as $key => [$label, $advice])@php $items = $groups[$key] ?? collect(); @endphp
<section class="check-section {{ $items->isEmpty() ? 'is-clear' : '' }}"><header><span class="check-icon"><x-icon :name="$items->isEmpty() ? 'circle-check' : $icons[$key]"/></span><div><h3>{{ $label }} <span class="pill">{{ $items->count() }}</span></h3><p class="muted">{{ $advice }}</p></div></header>
@if($items->isEmpty())<p class="check-clear"><x-icon name="check"/> Nothing outstanding.</p>@else
<div class="table-wrap"><table><thead><tr><th>LGEA</th><th>School</th><th>What is outstanding</th><th class="n">Count</th></tr></thead><tbody>
@foreach($items as $i)<tr><td>{{ $i['lgea'] }}</td><td><strong>{{ $i['school'] }}</strong></td><td>{{ $i['detail'] }}</td><td class="n">{{ number_format($i['count']) }}</td></tr>@endforeach
</tbody></table></div>@endif</section>
@endforeach
</x-card>
@endif


<x-card title="Lock policy matrix">
<p class="muted">What a closed session or a closed term refuses. Every write path calls one guard, <code>AcademicCalendar::assertWritable</code>. Saving publishes a new version of the policy.</p>
<form method="post">@csrf<input type="hidden" name="action" value="matrix"><div class="table-wrap"><table><thead><tr><th>Activity</th><th>Blocked when session closed</th><th>Blocked when term closed</th></tr></thead><tbody>
@foreach($matrix as $key => $m)<tr><td>{{ $m['label'] }}</td><td><input type="checkbox" name="block[{{ $key }}][session]" value="1" aria-label="{{ $m['label'] }}: session" @checked($m['session'])></td><td><input type="checkbox" name="block[{{ $key }}][term]" value="1" aria-label="{{ $m['label'] }}: term" @checked($m['term'])></td></tr>@endforeach
</tbody></table></div><button>Publish policy</button></form>
</x-card>
@endsection
