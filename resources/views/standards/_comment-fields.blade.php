{{-- Fields of one comment. Expects $c (min, max, teacher, head) and $many (repeating rows post arrays). --}}
@php $n = fn ($f) => $many ? $f.'[]' : $f; @endphp
<div class="bh-range"><label>From average<input type="number" name="{{ $n('min') }}" min="0" max="100" step="0.01" inputmode="decimal" value="{{ $c['min'] ?? '' }}" placeholder="Any"></label>
<label>To average<input type="number" name="{{ $n('max') }}" min="0" max="100" step="0.01" inputmode="decimal" value="{{ $c['max'] ?? '' }}" placeholder="Any"></label></div>
<label>Class teacher's comment<textarea name="{{ $n('teacher') }}" maxlength="300" rows="3" placeholder="e.g. A very good term. Keep it up.">{{ $c['teacher'] ?? '' }}</textarea></label>
<label>Head teacher's comment<textarea name="{{ $n('head') }}" maxlength="300" rows="3" placeholder="e.g. Well done. Aim higher next term.">{{ $c['head'] ?? '' }}</textarea></label>
