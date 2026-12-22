<form class="card row" method="get">@foreach(($keep ?? []) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
<label>School or office<select name="unit">@foreach($units as $u)<option value="{{ $u->id }}" @selected($u->id==$unit)>{{ $u->name }} ({{ $u->kind }})</option>@endforeach</select></label>{{ $slot ?? '' }}<button>Open</button></form>
