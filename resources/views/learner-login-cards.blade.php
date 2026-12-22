<!doctype html><html><head><meta charset="utf-8"><title>Login cards</title><style>
@page{margin:22pt}body{font-family:DejaVu Sans,sans-serif;font-size:8.5pt;color:#1d2733;margin:0}table{border-collapse:collapse;width:100%}
.sheet{page-break-after:always}.sheet.last{page-break-after:auto}.cell{width:50%;height:142pt;padding:5pt;vertical-align:top}
.card{border:1pt dashed #6b7785;height:138pt;overflow:hidden}.top{background:{{ $brand['primary'] }};color:#ffffff;padding:5pt 8pt;font-size:8pt}.top b{font-size:9pt}
.in{padding:5pt 8pt}.in td{padding:2.5pt 0}.k{width:30%;color:#5b6775}.name{font-size:10.5pt;font-weight:bold}.v{font-family:DejaVu Sans Mono,monospace;font-size:11pt;font-weight:bold}.foot{font-size:7pt;color:#5b6775;padding:0 8pt}
</style></head><body>
@foreach($list->chunk(10) as $page)<div class="sheet {{ $loop->last ? 'last' : '' }}"><table>@foreach($page->chunk(2) as $pair)<tr>@foreach($pair as $p)<td class="cell"><div class="card">
<div class="top"><b>{{ Str::limit($school->name, 46) }}</b><br>{{ $brand['short_name'] }} {{ isset($staff) ? 'staff' : 'learner' }} login card</div>
<div class="in"><div class="name">{{ Str::limit(trim("$p->surname, $p->first_name $p->middle_name"), 38) }}</div><table><tr><td class="k">{{ isset($staff) ? 'Work' : 'Class' }}</td><td>{{ $p->class ?? 'Not in a class' }}</td></tr>
<tr><td class="k">User ID</td><td class="v">{{ $p->username }}</td></tr><tr><td class="k">Password</td><td class="v">{{ $p->password }}</td></tr></table></div>
<div class="foot">@if(! empty($p->board))Email: {{ $p->board }}<br>@endif Sign in at {{ $address }}. Keep this card safe.</div></div></td>@endforeach @if($pair->count() === 1)<td class="cell"></td>@endif</tr>@endforeach</table></div>@endforeach
</body></html>
