{{-- A question as stored, with the correct answer marked. Only staff pages include this. --}}
<div class="qz"><div class="rich">{!! $q['body'] !!}</div>
@if($q['image'] ?? null)<img class="qz-pic" src="/learn/file/{{ $q['image'] }}" alt="{{ $alts[$q['image']] ?? '' }}" loading="lazy">@endif
@if($q['options'])<ol class="qz-options">@foreach($q['options'] as $i => $o)@php $ok = in_array($i, $q['answers']); @endphp<li @class(['is-right' => $ok])><b>{{ App\Questions::LETTERS[$i] ?? $i + 1 }}</b><span class="rich">{!! $o['text'] !!}</span>@if($o['image'] ?? null)<img class="qz-pic" src="/learn/file/{{ $o['image'] }}" alt="{{ $alts[$o['image']] ?? '' }}" loading="lazy">@endif @if($ok)<x-icon name="check"/><span class="sr-only">Correct</span>@endif</li>@endforeach</ol>
@elseif($q['answers'])<p class="qz-key"><strong>Answer:</strong> {!! App\Questions::key($q) !!}</p>@endif
@if($q['explanation'] ?? null)<div class="qz-why"><strong>Explanation</strong><div class="rich">{!! $q['explanation'] !!}</div></div>@endif</div>
