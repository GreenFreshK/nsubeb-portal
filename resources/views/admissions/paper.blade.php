@php $p = $brand['primary']; $ex = fn ($c) => $letters[$c->code]; $staff ??= null; @endphp
<!doctype html><html><head><meta charset="utf-8"><title>{{ $staff ? 'Staff list' : 'Learner admission sheet' }}</title><style>
@page{margin:24pt 28pt}body{font-family:DejaVu Sans,sans-serif;font-size:9pt;color:#1d2733;margin:0}table{width:100%;border-collapse:collapse}
.page{page-break-after:always}.page.last{page-break-after:auto}
.head td{background:{{ $p }};color:#ffffff;padding:7pt 12pt}.head .t{font-size:15pt;font-weight:bold}.head .r{text-align:right;font-size:9pt}
.info td{padding:6pt 4pt 5pt 0;font-size:10pt}.info b{color:{{ $p }}}.line{border-bottom:0.8pt solid #6b7785}
.how td{border:0.6pt solid #b7c2cf;background:#f3f6fa;padding:4pt 8pt;font-size:8pt;line-height:1.45}.how b{color:{{ $p }}}
.list{margin-top:6pt}.list th{background:{{ $p }};color:#ffffff;font-size:9pt;padding:4pt 5pt;text-align:left;border:0.8pt solid {{ $p }}}.list td{border:0.8pt solid #6b7785;height:16pt}
.list .n{width:4%;text-align:center;font-weight:bold;background:#eef2f7;font-size:8.5pt}.list th.n{background:{{ $p }};color:#ffffff}.list .g{width:9%}.list .e{width:11%}.list .w{width:25.3%}.five .w{width:20.5%}.five .b{width:15%}.five .d{text-align:center;color:#6b7785}.foot{margin-top:5pt}.foot td{font-size:8pt;color:#566170}
</style></head><body>
@for($page = 1; $page <= $pages; $page++)<div class="page {{ $page === $pages ? 'last' : '' }}">
<table class="head"><tr><td class="t">{{ $staff ? 'STAFF LIST' : 'LEARNER ADMISSION SHEET' }}</td><td class="r">{{ $brand['board_name'] }}<br>Page {{ $page }} of {{ $pages }}</td></tr></table>
<table class="info"><tr><td style="width:6%"><b>{{ $place ?? 'School' }}</b></td><td class="line" style="width:44%">{{ $school?->name }}</td>@if($staff)<td style="width:9%;padding-left:10pt"><b>Staff</b></td><td class="line">{{ $staff }}</td>@else<td style="width:7%;padding-left:10pt"><b>Class</b></td><td class="line" style="width:15%">{{ $class?->name }}</td><td style="width:9%;padding-left:10pt"><b>Session</b></td><td class="line">{{ $class?->period->name }}</td>@endif</tr></table>
<table class="how"><tr><td style="width:50%"><b>How to write</b>: CAPITAL LETTERS, dark pen, one {{ $staff ? 'person' : 'learner' }} on each line, inside the boxes. Cross out a mistake and use a new line.<br><b>Photo</b>: lay the page flat in good light and show all four corners.</td>
<td><b>Gender</b>: @foreach($genders as $c){{ $ex($c) }} = {{ $c->name }}@if(! $loop->last), @endif @endforeach<br><b>Religion</b>: @foreach($religions as $c){{ $ex($c) }} = {{ $c->name }}@if(! $loop->last), @endif @endforeach @if($staff)<br><b>Date of birth</b>: day / month / year, like 05/11/1984 @endif</td></tr></table>
<table class="list {{ $staff ? 'five' : '' }}"><thead><tr><th class="n">No.</th><th class="w">FIRST NAME</th><th class="w">MIDDLE NAME</th><th class="w">SURNAME</th><th class="g">GENDER</th><th class="e">RELIGION</th>@if($staff)<th class="b">DATE OF BIRTH</th>@endif</tr></thead><tbody>
@for($i = 1; $i <= $lines; $i++)<tr><td class="n">{{ ($page - 1) * $lines + $i }}</td><td></td><td></td><td></td><td></td><td></td>@if($staff)<td class="d">/ &nbsp; &nbsp; &nbsp; &nbsp; /</td>@endif</tr>@endfor
</tbody></table>
<table class="foot"><tr><td>Written by: ______________________________</td><td style="text-align:right">Date: ____________________</td></tr></table>
</div>@endfor
</body></html>
