@php $p = $board['primary']; @endphp
<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:22pt}body{font-family:DejaVu Sans,sans-serif;font-size:7.5pt;color:#1d2733}table{width:100%;border-collapse:collapse;margin:3pt 0}th,td{border:0.5pt solid #b7c2cf;padding:2.6pt 3.5pt;text-align:left}th{background:#eef2f7}
h1{font-size:15pt;margin:0;color:{{ $p }}}h2{font-size:8.5pt;margin:7pt 0 2pt;padding:3pt 5pt;color:#ffffff;background:{{ $p }}}p{margin:2pt 0}.page{page-break-after:always}.page:last-child{page-break-after:auto}
.rc-head{text-align:center;border:1pt solid #1d2733;padding:6pt}.rc-title{font-weight:bold;border-top:0.5pt solid #b7c2cf;padding-top:4pt;margin-top:4pt}.rc-draft{color:#a33a1d}.rc-info th{width:18%}.rc-info td{width:32%;font-weight:bold}
.rc-marks th{text-align:center}.rc-marks td{text-align:center}.rc-marks td:first-child,.rc-marks th:first-child{text-align:left}.rc-total{font-weight:bold;background:#eef2f7}.rc-summary{text-align:center;font-weight:bold;border:0.5pt solid #b7c2cf;padding:4pt;text-transform:uppercase}
.rc-scale{text-align:center;border:0.5pt solid #b7c2cf;padding:3pt}.rc-chip{background:#eef2f7;padding:1pt 5pt}.rc-best td{text-align:center;font-weight:bold;width:50%}.rc-good{background:#dcf3e3}.rc-focus{background:#fbe3e3}.rc-behaviour td{width:5%;text-align:center}
.rc-comments td{padding:4pt 5pt}.rc-comments th{text-align:center}.rc-no{width:5%;text-align:center}.rc-grade{width:16%;text-align:center}.rc-words{width:48%;text-align:center;font-weight:bold;color:{{ $p }}}.rc-domain{border:0;width:50%;padding:0 3pt;vertical-align:top}.rc-domains{margin:0}.rc-rate{width:22%;text-align:center}
.rc-sign{margin-top:14pt}.rc-sign td{border:0;text-align:center;vertical-align:top;height:60pt}</style></head><body>
@include('operations.result-card')
</body></html>
