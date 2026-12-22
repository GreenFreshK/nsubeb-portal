<form method="post">@csrf<input type="hidden" name="action" value="group">@if($g)<input type="hidden" name="id" value="{{ $g->id }}">@endif<div class="grid">
<label>Group name<input name="name" value="{{ $g->name ?? '' }}" required placeholder="Nigerian language"></label>
<label>Learner chooses<input type="number" name="choose" min="1" max="5" value="{{ $c['choose'] ?? 1 }}"></label>
@if($g)<label>Active<select name="active"><option value="1" @selected($g->active)>Yes</option><option value="0" @selected(! $g->active)>No</option></select></label>@endif</div>
<fieldset><legend>Subjects in the group</legend><div class="checks">@foreach($subjects->where('active', 1) as $s)<label><input type="checkbox" name="members[]" value="{{ $s->code }}" @checked(in_array($s->code, $c['subjects'] ?? []))> {{ $s->name }}</label>@endforeach</div></fieldset>
<button>{{ $g ? 'Save choice group' : 'Add choice group' }}</button></form>
