{{-- Form for the result format of a level. Expects $level (an App\ResultFormat::levels() item). After a refused save, $back is true and the form shows what was entered. --}}
@php $n = (int) (($back ? old('cas') : null) ?? (count($level->cas) ?: 1)); $marks = ($back ? old('ca') : null) ?? ($level->cas ?: [40]); $type = ($back ? old('type') : null) ?? $level->type;
$forMarks = array_diff(array_keys(App\ResultFormat::options()), array_keys(App\ResultFormat::SHOW_COMMENTS));
$show = $back ? old('show', []) : ($level->comments ? array_merge($level->options, array_intersect(App\ResultFormat::defaults(), $forMarks)) : $level->options); @endphp
@if($level->waits)<p class="notice">{{ $level->waits }} is closed or already has results, so it keeps its present format. What you save here starts by itself with the next session.@if($level->next) It replaces the new format that is already waiting.@endif</p>@endif
@if($back)<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<form method="post" action="/standards/formats" data-format-form>@csrf<input type="hidden" name="education" value="{{ $level->code }}">
<h3>Step 1: Marks or comments</h3>
<div class="gs-types">
<label class="gs-type"><input type="radio" name="type" value="marks" @checked($type === 'marks')><span><strong>CA and exam marks</strong><span class="muted">The same as the other classes: marks, a total, a grade and a remark.</span></span></label>
<label class="gs-type"><input type="radio" name="type" value="comments" @checked($type === 'comments')><span><strong>Comment results</strong><span class="muted">Teachers write a comment for each subject and choose a grade such as A or B. No CA, exam, total or position.</span></span></label></div>
@unless($level->grading)<p class="notice">No grading system covers {{ $level->name }} yet. <a href="/standards/grading">Open Grading systems</a> and tick {{ $level->name }} on one first.</p>@endunless
<div data-for-marks>
<div class="grid"><label>Number of CAs<select name="cas" data-plain data-ca-count>@for($i = 1; $i <= App\ResultFormat::MAX_CAS; $i++)<option value="{{ $i }}" @selected($n === $i)>{{ $i }} {{ $i === 1 ? 'CA' : 'CAs' }} + Exam</option>@endfor</select></label></div>
<div class="rf-marks">
@for($i = 1; $i <= App\ResultFormat::MAX_CAS; $i++)<label data-ca-row="{{ $i }}">CA {{ $i }} marks<input type="number" name="ca[]" min="0.1" max="100" step="0.1" inputmode="decimal" value="{{ $marks[$i - 1] ?? '' }}"></label>@endfor
<label class="rf-exam">Exam marks<input type="number" name="exam" min="0.1" max="100" step="0.1" inputmode="decimal" value="{{ ($back ? old('exam') : null) ?? $level->exam ?? 60 }}"></label></div>
<div class="rf-sum"><span class="pill" data-format-total role="status">CA and exam marks must total 100</span> <x-button type="button" size="sm" variant="secondary" data-share-marks>Share the CA marks equally</x-button></div>
</div>
<h3>Step 2: What the report card shows</h3>
<div class="rf-groups">
@foreach(App\ResultFormat::SHOW as $group => $items)
<fieldset class="rf-group"><legend>{{ $group }}</legend><label class="check pick-all"><input type="checkbox" data-check-all="{{ $level->code }}-{{ $loop->index }}"> All</label>
@foreach($items as $key => [$label])<label class="check" @if(in_array($key, $forMarks, true)) data-for-marks @endif><input type="checkbox" name="show[]" value="{{ $key }}" data-check-group="{{ $level->code }}-{{ $loop->parent->index }}" @checked(in_array($key, $show, true))> {{ $label }}</label>@endforeach</fieldset>
@endforeach
</div>
<div class="assign-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save result format</x-button></div>
</form>
