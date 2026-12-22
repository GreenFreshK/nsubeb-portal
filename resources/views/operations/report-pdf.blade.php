<!doctype html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:8.5pt;color:#16352f}h1{font-size:13pt;margin:0 0 4pt}p{margin:2pt 0;color:#4b6159}
table{width:100%;border-collapse:collapse;margin-top:8pt}th,td{border:0.5pt solid #b9cbc2;padding:3pt 4pt;text-align:left;vertical-align:top}th{background:#e8f1ec}
.brand{border-bottom:2pt solid #086046;padding-bottom:4pt;margin-bottom:6pt;font-weight:bold}
</style></head><body><div class="brand">{{ $brand }}</div><h1>{{ $title }}</h1>
<p>Generated {{ now()->toDateTimeString() }} by {{ auth()->user()->name }}</p>@foreach($meta as $k => $v)<p>{{ $k }}: {{ $v }}</p>@endforeach
<table><thead><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)<tr>@foreach((array) $row as $v)<td>{{ $v }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($headers) }}">No records.</td></tr>@endforelse
</tbody></table>@if($rows->count() >= 2000)<p>PDF output is limited to 2000 rows. Use Excel for the full report.</p>@endif</body></html>
