@extends('layout')
@section('title','Results')
@section('body')
@include('education.nav')
<h1>Results</h1>
<form class="card" method="get"><div class="grid">
<label>School or office<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }}</option>@endforeach</select></label>
<label>Class<select name="class"><option value="">Choose a class</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($class && $c->id==$class->id)>{{ $c->name }} / {{ $c->session_name }}</option>@endforeach</select></label>
@if($terms)<label>Term<select name="term">@foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->id==$term)>{{ $t->name }}</option>@endforeach</select></label>@endif
@if($subjects)<label>Subject<select name="subject"><option value="">All subjects</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected($subject && $s->id==$subject->id)>{{ $s->name }}</option>@endforeach</select></label>@endif
</div><button>Open</button></form>
@if($class && $term)
@php $hidden = '<input type="hidden" name="class" value="'.$class->id.'"><input type="hidden" name="term" value="'.$term.'">'; $state = $sheet->state ?? 'not started'; @endphp
<section class="card"><h2>Sheet status: <span class="pill">{{ $state }}</span></h2>
@php $byComment = App\Results::isComments($scheme); @endphp
@if(!$scheme)<p class="notice">No published assessment scheme applies to this class yet.</p>@elseif($byComment)
<p>This class has comment results. Write a comment for each learner in each subject and choose a grade: @foreach($scheme['bands'] as $g)<span class="pill">{{ $g['grade'] }} ({{ $g['min'] }} – {{ $g['max'] ?? 100 }}) {{ $g['remark'] }}</span> @endforeach</p>
@if($result)@php $need = count($result['learners']) * count($result['subjects']); $done = collect($result['learners'])->sum('complete'); @endphp<p class="muted">Comments done: {{ $done }} of {{ $need }}.</p>@endif @else
<p>Scheme: @foreach($scheme['components'] as $c){{ $c['name'] }} ({{ $c['max'] }})@if(!$loop->last), @endif @endforeach. Pass mark {{ $scheme['pass_mark'] }}%. Scores take at most one decimal place.</p>@endif
@if($sheet)<form method="post" class="inline">@csrf{!! $hidden !!}<input name="comment" placeholder="Comment" aria-label="Workflow comment">
@if($sheet->state==='draft' && App\Ops::can('results.enter',$class->unit_id))<button name="action" value="submit">Submit for approval</button>@endif
@if(in_array($sheet->state,['submitted']) && App\Ops::can('results.approve',$class->unit_id))<button name="action" value="approve">Approve</button>@endif
@if(in_array($sheet->state,['submitted','approved']) && App\Ops::can('results.approve',$class->unit_id))<button class="quiet" name="action" value="return">Return with comment</button>@endif
@if($sheet->state==='approved' && App\Ops::can('results.release',$class->unit_id))<button name="action" value="release">Release to learners</button>@endif</form>
<p><a href="/results?unit={{ $unit }}&class={{ $class->id }}&term={{ $term }}&export=xlsx">Broadsheet Excel</a> / <a href="/results?unit={{ $unit }}&class={{ $class->id }}&term={{ $term }}&export=pdf" target="_blank">Broadsheet PDF</a> / <a href="/results/card?sheet={{ $sheet->id }}" target="_blank">All report cards PDF</a> / <a href="/results/session?class={{ $class->id }}" target="_blank">Session report</a></p>@endif
</section>
@if($scheme && App\Ops::can('results.enter', $class->unit_id))<section class="card ll-rule"><div><h2>{{ $byComment ? 'Comments' : 'Marks' }}{{ $subject ? ': '.$subject->name : '' }}</h2><p class="muted">{{ $state === 'draft' || ! $sheet ? 'Type them, upload an Excel file or scan a mark sheet.' : 'The sheet is '.$state.', so they are locked. Approvers can make a correction with a reason below.' }}</p></div>
<div class="page-actions"><x-button :href="'/marks?'.http_build_query(array_filter(['class' => $class->id, 'term' => $term, 'subject' => $subject?->id]))" icon="pencil-line">{{ $state === 'draft' || ! $sheet ? 'Enter marks' : 'Open marks' }}</x-button><x-button href="/marks/remarks?class={{ $class->id }}&term={{ $term }}" variant="secondary" icon="notebook-pen">Comments and behaviour</x-button></div></section>@endif
@if($result && count($result['learners']))
@if($byComment)<section class="card"><h2>Summary</h2><table><thead><tr><th>Learner</th>@foreach($result['subjects'] as $s)<th>{{ $s->name }}</th>@endforeach<th>Card</th></tr></thead><tbody>
@foreach($result['learners'] as $pid=>$l)<tr><td>{{ $l['person']->surname }}, {{ $l['person']->first_name }}</td>@foreach($result['subjects'] as $sid=>$s)<td><strong>{{ $l['subjects'][$sid]['grade'] ?? '-' }}</strong>@if($l['subjects'][$sid]['remark'] ?? null)<br><small>{{ $l['subjects'][$sid]['remark'] }}</small>@endif</td>@endforeach<td><a href="/results/card?sheet={{ $sheet->id }}&person={{ $pid }}&format=html">View</a></td></tr>@endforeach</tbody></table></section>
@else<section class="card"><h2>Summary</h2><table><thead><tr><th>Pos.</th><th>Learner</th>@foreach($result['subjects'] as $s)<th>{{ $s->name }}</th>@endforeach<th>Average %</th><th>Card</th></tr></thead><tbody>
@foreach(collect($result['learners'])->sortBy(fn($l)=>$l['position']??PHP_INT_MAX) as $pid=>$l)<tr><td>{{ $l['position'] ?? '-' }}</td><td>{{ $l['person']->surname }}, {{ $l['person']->first_name }}</td>
@foreach($result['subjects'] as $sid=>$s)<td>@if(isset($l['subjects'][$sid])){{ App\Results::fmt($l['subjects'][$sid]['total']) }} {{ $l['subjects'][$sid]['grade'] }}@if($l['subjects'][$sid]['position'])<br><small>pos {{ $l['subjects'][$sid]['position'] }}</small>@endif @endif</td>@endforeach
<td>{{ App\Results::fmt($l['average']) }}</td><td><a href="/results/card?sheet={{ $sheet->id }}&person={{ $pid }}&format=html">View</a></td></tr>@endforeach</tbody>
<tfoot><tr><td></td><td>Class mean / max / min</td>@foreach($result['subjects'] as $sid=>$s)<td>@if(isset($result['stats'][$sid])){{ App\Results::fmt($result['stats'][$sid]['mean']) }} / {{ App\Results::fmt($result['stats'][$sid]['max']) }} / {{ App\Results::fmt($result['stats'][$sid]['min']) }}@endif</td>@endforeach<td></td><td></td></tr></tfoot></table></section>@endif
@endif
@if($sheet && in_array($sheet->state,['submitted','approved']) && App\Ops::can('results.approve',$class->unit_id))
<details class="card"><summary>Head teacher comments</summary><form method="post">@csrf{!! $hidden !!}<input type="hidden" name="action" value="behaviour"><input type="hidden" name="kind" value="head">
@foreach($roster as $p)@php $ready = App\Behaviour::suggestions($bank, 'head', $result['learners'][$p->id]['average'] ?? null); @endphp<div class="suggest"><label>{{ $p->surname }}, {{ $p->first_name }}<input name="comment[{{ $p->id }}]" maxlength="500" value="{{ ($comments[$p->id] ?? collect())->firstWhere('kind','head')->body ?? '' }}"></label>@if($ready)<select data-plain data-ready-comment aria-label="Ready comments for {{ $p->surname }}"><option value="">Use a ready comment</option>@foreach($ready as $words)<option>{{ $words }}</option>@endforeach</select>@endif</div>@endforeach<button>Save comments</button></form></details>
@endif
@if($sheet && in_array($sheet->state,['submitted','approved','released']) && App\Ops::can('results.approve',$class->unit_id) && $scheme)
<details class="card"><summary>Moderation: correct a {{ $byComment ? 'comment or grade' : 'score' }}</summary><form method="post">@csrf{!! $hidden !!}<input type="hidden" name="action" value="revise"><div class="grid">
<label>Learner<select name="person">@foreach($roster as $p)<option value="{{ $p->id }}">{{ $p->surname }}, {{ $p->first_name }}</option>@endforeach</select></label>
<label>Subject<select name="subject">@foreach(App\Results::subjects($class->id) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
@if($byComment)<input type="hidden" name="component" value="comment"><label>New comment<input name="note" maxlength="300" placeholder="Leave blank to keep the comment"></label><label>New grade<select name="grade" data-plain><option value="">Keep the grade</option>@foreach($scheme['bands'] as $g)<option value="{{ $g['key'] }}">{{ $g['grade'] }}</option>@endforeach</select></label></div>
@else<label>Component<select name="component">@foreach($scheme['components'] as $c)<option value="{{ $c['code'] }}">{{ $c['name'] }}</option>@endforeach</select></label>
<label>New mark (a number, A, X or blank)<input name="value" maxlength="8"></label></div>@endif<label>Reason<input name="reason" required minlength="5" maxlength="240"></label><button>Save correction</button></form>
@php $named = fn ($score, $absent, $component) => $absent ? 'A' : ($component === 'comment' ? (collect($scheme['bands'])->firstWhere('key', (int) $score)['grade'] ?? 'not graded') : $score); @endphp
@foreach($revisions as $v)<p>{{ $v->created_at }}: learner {{ $v->person_id }} / {{ $v->component }} {{ $named($v->old_score, $v->old_absent, $v->component) }} to {{ $named($v->new_score, $v->new_absent, $v->component) }}@if($v->old_note !== $v->new_note), comment "{{ $v->old_note }}" to "{{ $v->new_note }}"@endif. {{ $v->reason }}</p>@endforeach</details>
@endif
@if($steps->isNotEmpty())<details class="card"><summary>Workflow history</summary>@foreach($steps as $s)<p>{{ $s->created_at }} / {{ $s->officer_name }} / {{ $s->from_stage }} to {{ $s->to_stage }} {{ $s->comment }}</p>@endforeach</details>@endif
@endif
@endsection
