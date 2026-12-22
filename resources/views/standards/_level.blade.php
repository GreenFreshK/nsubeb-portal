<form method="post">@csrf<input type="hidden" name="action" value="level">@if($l)<input type="hidden" name="id" value="{{ $l->id }}">@endif<div class="grid">
<label>Education level<select name="parent_id">@foreach($educations as $e)<option value="{{ $e->id }}" @selected(($l->parent_id ?? 0) == $e->id)>{{ $e->name }}</option>@endforeach</select></label>
<label>Name<input name="name" value="{{ $l->name ?? '' }}" required></label>@if($l)<label>Short name<input name="short_name" value="{{ $l->short_name }}"></label>@endif
@if($l)<label>Order<input type="number" name="position" value="{{ $l->position }}" min="0"></label>@endif
<label>Progresses to<select name="next"><option value="">None (exit level)</option>@foreach($levels as $o)<option value="{{ $o->id }}" @selected(($progressions[$l->id ?? 0] ?? 0) == $o->id)>{{ $o->name }}</option>@endforeach</select></label>
@if($l)<label>Active<select name="active"><option value="1" @selected($l->active)>Yes</option><option value="0" @selected(! $l->active)>No</option></select></label>@endif</div><button>Save class level</button></form>
