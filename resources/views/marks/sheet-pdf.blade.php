<!doctype html><html><head><meta charset="utf-8"><style>
@page{margin:26px 28px 40px}body{font-family:Helvetica,Arial,sans-serif;font-size:10px;color:#111}
.h{width:100%;border-collapse:collapse;margin-bottom:8px}.h td{padding:0;vertical-align:top}.b{font-size:13px;font-weight:bold}.c{font-size:12px;font-weight:bold;margin-top:2px}
.s{text-align:right;font-family:Courier,monospace;font-size:17px;font-weight:bold}.s small{font-family:Helvetica;font-size:8px;font-weight:normal}
.m{width:100%;border-collapse:collapse}.m th,.m td{border:1.2px solid #111}.m th{background:#eee;padding:5px;font-size:9.5px}.m td{height:25px;padding:0 5px}
.m .k{width:44px;font-family:Courier,monospace;font-size:14px;font-weight:bold;text-align:center}.m .i{width:98px;font-size:8.5px}.m .x{width:62px}.m tr{page-break-inside:avoid}
.f{margin:8px 0 12px;font-size:9px}.g{width:100%;margin-top:30px}.g td{width:50%;padding-right:24px}.l{border-top:1px solid #111;padding-top:3px}
</style></head><body>
<table class="h"><tr><td><div class="b">{{ $brand['board_name'] }}</div><div>{{ $school }}</div><div class="c">{{ $subject->name }}: {{ $class->name }}, {{ $term->name }}, {{ $session }}</div></td><td class="s"><small>Sheet</small> {{ $code }}</td></tr></table>
<div class="f">Write one mark in each box with a dark pen, in clear figures. A = absent, X = exempt. Leave a box empty when there is no mark. Do not write on the line codes. Photograph the whole page from above, in good light.</div>
<table class="m"><thead><tr><th>Code</th><th>Learner ID</th><th>Name</th>@foreach($scheme['components'] as $c)<th>{{ $c['name'] }}<br>/{{ App\Marks::num($c['max']) }}</th>@endforeach</tr></thead><tbody>
@foreach($people as $p)<tr><td class="k">{{ $codes[$p->id] }}</td><td class="i">{{ $p->identifier }}</td><td>{{ $p->surname }}, {{ $p->first_name }}</td>@foreach($scheme['components'] as $c)<td class="x"></td>@endforeach</tr>@endforeach</tbody></table>
<table class="g"><tr><td><div class="l">Teacher's name and signature</div></td><td><div class="l">Date</div></td></tr></table>
</body></html>
