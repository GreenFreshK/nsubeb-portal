<form method="post">@csrf<input type="hidden" name="action" value="subject">@if($s)<input type="hidden" name="id" value="{{ $s->id }}">@endif<div class="grid">
<label>Subject name<input name="name" value="{{ $s->name ?? '' }}" required maxlength="120" placeholder="Basic Science and Technology"></label>
<label>Classification<select name="parent_id" required>@foreach($categories->where('active', 1) as $c)<option value="{{ $c->id }}" @selected($s ? $s->parent_id == $c->id : $c->code === 'subject-category-optional')>{{ $c->name }}</option>@endforeach</select></label>
@if($s)<label>Short name<input name="short_name" value="{{ $s->short_name }}" maxlength="40"></label>
<label>Active<select name="active"><option value="1" @selected($s->active)>Yes</option><option value="0" @selected(! $s->active)>No</option></select></label>@endif</div>
@unless($s)<p class="muted">The code and short name are created from the name.</p>@endunless
<button>{{ $s ? 'Save subject' : 'Add subject' }}</button></form>
