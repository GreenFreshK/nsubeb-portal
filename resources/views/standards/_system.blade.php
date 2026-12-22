{{-- Create or edit a grading system. Expects $s (a Grading::systems() item or null), $systems and $educations. --}}
@php $taken = $systems->reject(fn ($x) => $s && $x->code === $s->code)->flatMap(fn ($x) => $x->education->map(fn () => $x->title)); @endphp
<form method="post">@csrf<input type="hidden" name="action" value="system">@if($s)<input type="hidden" name="system" value="{{ $s->code }}"><input type="hidden" name="base" value="{{ $s->work->id }}">@endif
<div class="grid"><label>Name<input name="title" required maxlength="120" value="{{ $s->title ?? '' }}" placeholder="e.g. Primary Grading System"></label>
<label>Pass mark (%)<input type="number" name="pass_mark" min="0" max="100" step="0.01" value="{{ $s->body['pass_mark'] ?? 40 }}"></label></div>
<fieldset><legend>Education levels that use it</legend><div class="checks">@foreach($educations as $e)@if($s && $s->education->has($e->code) || $e->active)<label @class(['muted' => $taken->has($e->code)])><input type="checkbox" name="education[]" value="{{ $e->code }}" @checked($s && $s->education->has($e->code)) @disabled($taken->has($e->code))> {{ $e->name }}@if($taken->has($e->code)) (uses {{ $taken[$e->code] }})@endif</label>@endif @endforeach</div></fieldset>
@if(! $s && $systems->isNotEmpty())<label>Start with<select name="copy"><option value="">No grades, I will add them</option>@foreach($systems as $x)<option value="{{ $x->code }}">The grades of {{ $x->title }}</option>@endforeach</select></label>@endif
<button>{{ $s ? 'Save' : 'Create grading system' }}</button></form>
