<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $book['title'] }}</title><style>
@page{margin:22mm 20mm 20mm}
body{font-family:"DejaVu Sans",sans-serif;font-size:12pt;line-height:1.6;color:#1f2937}
.cover{margin:0 0 10mm;padding:12mm 10mm;background:#1d4ed8;color:#fff}
.cover h1{margin:0 0 3mm;font-size:26pt;line-height:1.2}.cover p{margin:0}
h2{margin:8mm 0 2mm;font-size:15pt;color:#1d4ed8;page-break-after:avoid}
p{margin:0 0 3mm}
</style></head><body><div class="cover"><h1>{{ $book['title'] }}</h1><p>{{ $book['creator'] }}</p></div><p><i>{{ $book['about'] }}</i></p>
@foreach(preg_split('/\n\s*\n/', $book['body']) as $part)@if(str_starts_with($part, '# '))<h2>{{ substr($part, 2) }}</h2>@else<p>{!! nl2br(e($part)) !!}</p>@endif
@endforeach</body></html>
