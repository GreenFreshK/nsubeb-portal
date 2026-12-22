<!doctype html><html><head><meta charset="utf-8"><style>
@page{margin:0}body{margin:0;font-family:DejaVu Sans,sans-serif;color:#16352f}
.side{position:relative;width:242pt;height:152pt;overflow:hidden}.side+.side{page-break-before:always}.v{word-break:break-all}
.head{position:absolute;left:0;top:0;width:242pt;height:32pt}.bar{position:absolute;left:0;top:32pt;width:242pt;height:3pt}
.h1{position:absolute;left:10pt;top:5pt;font-size:9pt;font-weight:bold;color:#fff}.h2{position:absolute;left:10pt;top:18pt;font-size:6pt;color:#fff}
.photo{position:absolute;left:10pt;top:42pt;width:50pt;height:62pt;border:0.5pt solid #c9d6cf}
.fields{position:absolute;left:68pt;top:40pt;width:110pt}.k{font-size:4.6pt;color:#5b6f67;text-transform:uppercase}.v{font-size:6.8pt;font-weight:bold;margin-bottom:2pt}
.qr{position:absolute;right:8pt;bottom:8pt;width:52pt;height:52pt}.meta{position:absolute;left:10pt;bottom:8pt;font-size:5pt;color:#5b6f67}
.back{padding:16pt;font-size:6.5pt}
</style></head><body>
@foreach($cards as $p)
<div class="side"><div class="head" style="background:{{ $p->body['colour'] }}"></div><div class="bar" style="background:{{ $p->body['accent'] }}"></div>
<div class="h1">{{ $p->body['heading'] }}</div><div class="h2">{{ $p->body['subheading'] ?? '' }}</div>
@if($p->photo)<img class="photo" src="{{ $p->photo }}">@else<div class="photo"></div>@endif
<div class="fields">@foreach($p->values as $k => $v)<div class="k">{{ $p->labels[$k] }}</div><div class="v">{{ \Illuminate\Support\Str::limit($v, 34) }}</div>@endforeach</div>
<div class="meta">Card {{ $p->card->number }}<br>Valid until {{ $p->card->valid_until }}<br>{{ $p->body['signatory'] ?? '' }}</div>
<img class="qr" src="{{ $p->qr }}"></div>
<div class="side"><div class="back"><strong>{{ $brand }}</strong><p>{{ $p->body['back_text'] ?? '' }}</p><p>Verify this card by scanning the QR code or visiting:<br>{{ $p->url }}</p><p>This card remains the property of the issuing authority.</p></div></div>
@endforeach
</body></html>
