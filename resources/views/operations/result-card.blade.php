{{-- The report card, on screen and in the PDF. What it shows comes from the level's result format (App\ResultFormat::SHOW). --}}
@php
$scheme = $res['scheme']; $fmt = fn ($v) => App\Results::fmt($v); $comments = App\Results::isComments($scheme);
$on = fn ($k) => ! isset($scheme['options']) || in_array($k, $scheme['options'], true);
$cas = collect($scheme['components'])->reject(fn ($x) => $x['code'] === 'exam'); $exam = collect($scheme['components'])->firstWhere('code', 'exam');
$split = $on('ca_breakdown') || ! $exam || $cas->isEmpty();
$cell = fn ($x) => $x ? ($x['absent'] ? 'ABS' : (($x['exempt'] ?? false) ? 'EX' : $fmt($x['t']))) : '-';
$gradeOf = fn ($pct) => $pct === null ? null : collect($scheme['bands'])->first(fn ($b) => $pct >= (int) round($b['min'] * 10));
@endphp
@php $boardName = str_starts_with($board['board_name'], $board['state_name']) ? $board['board_name'] : $board['state_name'].' '.$board['board_name']; $traits = $behaviours->where('active', 1); @endphp
@foreach($cards as $c)@php $l = $c->row; $mine = collect($l['subjects']); $marked = $mine->filter(fn ($x) => $x['pct'] !== null); $avg = $gradeOf($l['average']); $no = $line = 0; @endphp
<div class="page rc @if($html) card @endif">
<div class="rc-head"><h1>{{ $class->school }}</h1><p>{{ $boardName }}</p><p class="rc-title">{{ $comments ? 'LEARNER COMMENT RESULT' : 'LEARNER PROGRESS REPORT' }}: {{ mb_strtoupper($term->name) }}@if($session), {{ $session }} SESSION @endif</p>
@if($sheet->state !== 'released')<p class="rc-draft">Sheet status: {{ $sheet->state }} (not released, for internal review only)</p>@endif</div>
<h2>{{ ++$no }}. LEARNER INFORMATION</h2>
<table class="rc-info"><tbody><tr><th>Name</th><td>{{ $l['person']->surname }}, {{ $l['person']->first_name }}</td><th>Class</th><td>{{ $class->name }}</td></tr>
<tr><th>Learner ID</th><td>{{ $l['person']->identifier }}</td><th>Gender</th><td>{{ $genders[$l['person']->gender ?? 0] ?? '-' }}</td></tr>
<tr><th>Class teacher</th><td colspan="3">{{ $class->teacher ?? '-' }}</td></tr>
@if($on('attendance'))<tr><th>Times present</th><td>{{ $c->attendance['present'] }}</td><th>Times school opened</th><td>{{ $opened ?: '-' }}</td></tr>@endif
@if($on('vacation_resumption'))<tr><th>Vacation date</th><td>{{ $term->vacation ? \Illuminate\Support\Carbon::parse($term->vacation)->format('d/m/Y') : '-' }}</td><th>Resumption date</th><td>{{ $term->resumption ? \Illuminate\Support\Carbon::parse($term->resumption)->format('d/m/Y') : '-' }}</td></tr>@endif</tbody></table>
@if($comments)<h2>{{ ++$no }}. COMMENTS BY SUBJECT</h2>
<div class="table-wrap"><table class="rc-comments"><thead><tr><th class="rc-no">#</th><th>Subject</th><th>Comment</th>@if($on('grade'))<th class="rc-grade">Grade</th>@endif</tr></thead><tbody>
@foreach($res['subjects'] as $sid => $s)@if(isset($l['subjects'][$sid]))<tr><td class="rc-no">{{ ++$line }}</td><td><strong>{{ $s->name }}</strong></td><td class="rc-words">{{ $l['subjects'][$sid]['remark'] ?? '' }}</td>@if($on('grade'))<td class="rc-grade">{{ $l['subjects'][$sid]['grade'] ?? '' }}</td>@endif</tr>@endif @endforeach</tbody></table></div>
<p class="rc-summary">Total subjects: {{ $mine->count() }}</p>
@else<h2>{{ ++$no }}. COGNITIVE DOMAIN (ACADEMIC PERFORMANCE)</h2>
<div class="table-wrap"><table class="rc-marks"><thead><tr><th>Subject</th>
@if($split)@foreach($scheme['components'] as $comp)<th>{{ $comp['name'] }} ({{ $comp['max'] }})</th>@endforeach @else<th>C.A. ({{ $cas->sum('max') }})</th><th>Exam ({{ $exam['max'] }})</th>@endif
@if($on('subject_highest'))<th>Highest</th>@endif @if($on('subject_lowest'))<th>Lowest</th>@endif @if($on('subject_average'))<th>Subject average</th>@endif<th>Total</th>@if((int) $res['max_total'] !== 1000)<th>%</th>@endif
@if($on('grade'))<th>Grade</th>@endif @if($on('remark'))<th>Remark</th>@endif @if($on('subject_position'))<th>Position</th>@endif</tr></thead><tbody>
@foreach($res['subjects'] as $sid => $s)@if(isset($l['subjects'][$sid]))@php $x = $l['subjects'][$sid]; $st = $res['stats'][$sid] ?? null; $ca = $cas->map(fn ($comp) => $x['cells'][$comp['code']] ?? null); @endphp<tr><td>{{ $s->name }}</td>
@if($split)@foreach($scheme['components'] as $comp)<td>{{ $cell($x['cells'][$comp['code']] ?? null) }}</td>@endforeach @else<td>{{ $ca->contains(null) ? '-' : $fmt($ca->sum(fn ($v) => $v['absent'] || ($v['exempt'] ?? false) ? 0 : $v['t'])) }}</td><td>{{ $cell($x['cells']['exam'] ?? null) }}</td>@endif
@if($on('subject_highest'))<td>{{ $fmt($st['max'] ?? null) }}</td>@endif @if($on('subject_lowest'))<td>{{ $fmt($st['min'] ?? null) }}</td>@endif @if($on('subject_average'))<td>{{ $fmt($st['mean'] ?? null) }}</td>@endif<td class="rc-total">{{ $fmt($x['total']) }}</td>@if((int) $res['max_total'] !== 1000)<td>{{ $fmt($x['pct']) }}</td>@endif
@if($on('grade'))<td>{{ $x['grade'] ?? '-' }}</td>@endif @if($on('remark'))<td>{{ $x['remark'] ?? ($x['total'] !== null ? '' : 'Incomplete') }}</td>@endif @if($on('subject_position'))<td>{{ $x['position'] ? $x['position'].' of '.$st['count'] : '-' }}</td>@endif</tr>@endif @endforeach</tbody></table></div>
@php $summary = array_filter([$on('total') ? 'Total '.$fmt($l['grand']).' / '.$fmt($l['max']) : null, $on('average') ? 'Your average '.$fmt($l['average']).'%'.($avg ? ' | Grade '.$avg['grade'].' | '.$avg['remark'] : '') : null,
$on('class_position') && isset($l['position']) ? 'Class position '.$l['position'].' of '.$res['ranked'] : null, $on('class_average') && $res['class'] ? 'Class average '.$fmt($res['class']['mean']).'%' : null,
$on('class_range') && $res['class'] ? 'Class highest average '.$fmt($res['class']['max']).'% | Class lowest average '.$fmt($res['class']['min']).'%' : null]); @endphp
@if($mine->pluck('note')->filter()->isNotEmpty())<h2>{{ ++$no }}. SUBJECT TEACHERS' COMMENTS</h2>
<table class="rc-comments"><tbody>@foreach($res['subjects'] as $sid => $s)@if($l['subjects'][$sid]['note'] ?? null)<tr><td><strong>{{ $s->name }}</strong></td><td class="rc-words">{{ $l['subjects'][$sid]['note'] }}</td></tr>@endif @endforeach</tbody></table>@endif
@if($summary)<p class="rc-summary">{{ implode(' | ', $summary) }}</p>@endif @endif
@if($on('grading_scale') && $scheme['bands'])<p class="rc-scale"><strong>Grading scale:</strong> @foreach($scheme['bands'] as $b){{ $b['grade'] }} ({{ $b['min'] }} - {{ $b['max'] ?? ($loop->first ? 100 : 'below '.$scheme['bands'][$loop->index - 1]['min']) }}) @if(! $loop->last) | @endif @endforeach</p>@endif
@if($on('grade_distribution') && $mine->whereNotNull('grade')->isNotEmpty())<p class="rc-scale"><strong>Grade distribution:</strong> @foreach($scheme['bands'] as $b)@php $k = $mine->where('grade', $b['grade'])->count(); @endphp @if($k)<span class="rc-chip">{{ $b['grade'] }}: {{ $k }}</span> @endif @endforeach</p>@endif
@if($on('best_subject') && $marked->count() > 1)@php $best = $marked->sortByDesc('pct')->keys()->first(); $focus = $marked->sortBy('pct')->keys()->first(); @endphp
<table class="rc-best"><tbody><tr><td class="rc-good">Best subject: {{ $res['subjects'][$best]->name }} ({{ $fmt($marked[$best]['pct']) }}%)</td><td class="rc-focus">Focus area: {{ $res['subjects'][$focus]->name }} ({{ $fmt($marked[$focus]['pct']) }}%)</td></tr></tbody></table>@endif
@if($on('behaviour') && ($c->ratings->isNotEmpty() || $traits->isNotEmpty()))<h2>{{ ++$no }}. BEHAVIOURAL DOMAIN</h2>
@if($c->ratings->isNotEmpty())@php $domains = $c->ratings->filter(fn ($rt) => isset($behaviours[$rt->behaviour]))->sortBy(fn ($rt) => $behaviours->keys()->search($rt->behaviour))->groupBy(fn ($rt) => $behaviours[$rt->behaviour]->domain ?? 'Behaviour'); @endphp
<table class="rc-domains"><tbody>@foreach($domains->chunk(2) as $pair)<tr>@foreach($pair as $domain => $rows)<td class="rc-domain"><table><thead><tr><th>{{ mb_strtoupper($domain) }} SKILLS</th><th class="rc-rate">Rating</th></tr></thead><tbody>
@foreach($rows as $rt)<tr><td>{{ $behaviours[$rt->behaviour]->name }}</td><td class="rc-rate">{{ $rt->rating }}</td></tr>@endforeach</tbody></table></td>@endforeach @if($pair->count() < 2)<td class="rc-domain"></td>@endif</tr>@endforeach</tbody></table>
@else<table class="rc-behaviour"><tbody>@foreach($traits->values()->chunk(4) as $chunk)<tr>@foreach($chunk as $trait)<th>{{ $trait->name }}</th><td>-</td>@endforeach @for($i = $chunk->count(); $i < 4; $i++)<th></th><td></td>@endfor</tr>@endforeach</tbody></table>@endif
@if($on('rating_key') && $ratingKey->isNotEmpty())<p class="rc-scale"><strong>Rating key:</strong> {{ $ratingKey->map(fn ($name, $v) => "$v $name")->join(' | ') }}</p>@endif @endif
@php $signs = array_filter(['teacher' => $on('teacher_comment') ? 'Class teacher' : null, 'stamp' => $on('stamp') ? 'School stamp' : null, 'head' => $on('head_comment') ? 'Head teacher' : null]); @endphp
@if($signs)<table class="rc-sign"><tbody><tr>@foreach($signs as $kind => $label)<td><strong>{{ mb_strtoupper($label) }}</strong><br>{{ $kind === 'stamp' ? '' : ($c->comments[$kind] ?? '') }}</td>@endforeach</tr></tbody></table>@endif
</div>@endforeach
