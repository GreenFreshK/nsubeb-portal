<form method="post">@csrf<input type="hidden" name="action" value="category">@if($c)<input type="hidden" name="id" value="{{ $c->id }}">@endif<div class="grid">
<label>Classification name<input name="name" value="{{ $c->name ?? '' }}" required maxlength="120" placeholder="Core"></label>
@if($c)<label>Order<input type="number" name="position" value="{{ $c->position }}" min="0"></label>
<label>Active<select name="active"><option value="1" @selected($c->active)>Yes</option><option value="0" @selected(! $c->active)>No</option></select></label>@endif</div>
<button>{{ $c ? 'Save classification' : 'Add classification' }}</button></form>
