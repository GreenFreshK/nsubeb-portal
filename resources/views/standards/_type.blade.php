<form method="post">@csrf @if($t)<input type="hidden" name="id" value="{{ $t->id }}">@endif<div class="grid">
<label>Name<input name="name" value="{{ $t->name ?? '' }}" required></label>
@if($t)<label>Order<input type="number" name="position" value="{{ $t->position }}" min="0"></label>@endif<input type="hidden" name="active" value="1"></div>
<fieldset><legend>Education levels offered</legend><div class="checks">@foreach($educations as $e)<label><input type="checkbox" name="educations[]" value="{{ $e->id }}" @checked(in_array($e->id, $mapping[$t->id ?? 0] ?? []))> {{ $e->name }}</label>@endforeach</div></fieldset>
<button>Save school type</button></form>
