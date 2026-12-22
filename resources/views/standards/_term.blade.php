<form method="post">@csrf<input type="hidden" name="action" value="term"><input type="hidden" name="parent_id" value="{{ $s->id }}">@if($t)<input type="hidden" name="id" value="{{ $t->id }}">@endif
<div class="grid"><label>Term<select name="position">@foreach(App\AcademicCalendar::TERM_NAMES as $n => $label)<option value="{{ $n }}" @selected(($t->position ?? $pos ?? 1) == $n)>{{ $label }}</option>@endforeach</select></label>
<label>Vacation date<input type="date" name="vacation" required value="{{ $t->vacation ?? '' }}"></label>
<label>Next term resumes<input type="date" name="resumption" value="{{ $t->resumption ?? '' }}"></label>
<label>Times school opened<input type="number" name="days" min="0" max="200" value="{{ $t->days ?? '' }}"></label></div>
<button>{{ $t ? 'Save term' : 'Add term' }}</button></form>
