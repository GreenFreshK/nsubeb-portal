{{-- Digital card front. Colours are validated hex values; text is escaped. --}}
<figure class="idcard"><svg viewBox="0 0 340 214" role="img" aria-label="{{ $p->body['heading'] }} identity card {{ $p->card->number }}" xmlns="http://www.w3.org/2000/svg">
<rect width="340" height="214" rx="12" fill="#ffffff" stroke="{{ $p->body['colour'] }}" stroke-width="2"/>
<rect width="340" height="44" rx="12" fill="{{ $p->body['colour'] }}"/><rect y="32" width="340" height="12" fill="{{ $p->body['colour'] }}"/>
<rect y="44" width="340" height="4" fill="{{ $p->body['accent'] }}"/>
<text x="14" y="21" fill="#ffffff" font-size="13" font-weight="700">{{ $p->body['heading'] }}</text>
<text x="14" y="37" fill="#ffffff" font-size="9">{{ $p->body['subheading'] ?? '' }}</text>
@if($p->photo)<image href="{{ $p->photo }}" x="14" y="58" width="70" height="86" preserveAspectRatio="xMidYMid slice"/>@else<rect x="14" y="58" width="70" height="86" fill="#eef3f0" stroke="#c9d6cf"/><text x="49" y="104" font-size="8" text-anchor="middle" fill="#5b6f67">No photo</text>@endif
@php $y = 66; @endphp
@foreach($p->values as $k => $v)<text x="94" y="{{ $y }}" font-size="7" fill="#5b6f67">{{ strtoupper($p->labels[$k]) }}</text><text x="94" y="{{ $y + 10 }}" font-size="10" font-weight="600" fill="#16352f">{{ \Illuminate\Support\Str::limit($v, 30) }}</text>@php $y += 21; @endphp @endforeach
<text x="14" y="160" font-size="8" fill="#5b6f67">CARD {{ $p->card->number }}</text>
<text x="14" y="172" font-size="8" fill="#5b6f67">VALID UNTIL {{ $p->card->valid_until }}</text>
<text x="14" y="200" font-size="8" fill="{{ $p->body['colour'] }}">{{ $p->body['signatory'] ?? '' }}</text>
{!! str_replace('<svg ', '<svg x="262" y="134" width="70" height="70" ', preg_replace('/ width="\d+" height="\d+"/', '', $p->qr, 1)) !!}
</svg></figure>
