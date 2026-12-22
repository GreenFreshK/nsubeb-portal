{{-- One grade's fields. Optional $g (existing grade), $many (repeating rows post arrays). --}}
@php $n = fn ($f) => ($many ?? false) ? $f.'[]' : $f; @endphp
<label>Grade name<input name="{{ $n('name') }}" required value="{{ $g['grade'] ?? '' }}" maxlength="20" pattern="[A-Za-z0-9+\-\/ ]+" title="Letters, numbers, +, - and /" placeholder="e.g. A, B+"></label>
<label>Start marks (%)<input name="{{ $n('min') }}" type="number" inputmode="decimal" min="0" max="100" step="0.01" required value="{{ $g['min'] ?? '' }}" placeholder="e.g. 70"></label>
<label>End marks (%)<input name="{{ $n('max') }}" type="number" inputmode="decimal" min="0" max="100" step="0.01" required value="{{ $g['max'] ?? '' }}" placeholder="e.g. 100"></label>
<label>Remark<input name="{{ $n('remark') }}" maxlength="60" required value="{{ $g['remark'] ?? '' }}" placeholder="e.g. Excellent"></label>

