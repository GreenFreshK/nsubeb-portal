@extends('layout')
@section('title', 'Check the marks')
@section('body')
@php $words = ['new' => 'New', 'changed' => 'Changed', 'same' => 'Already there', 'invalid' => 'Refused']; $save = $count['new'] + $count['changed']; @endphp
<x-page-header title="Check the marks" :subtitle="($subject->name ?? 'All subjects').' · '.$class->name.' · '.$term->name"><x-button href="{{ $back }}" variant="secondary" icon="arrow-left">Back</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($b->state === 'preview')<x-alert type="info">Nothing has been saved yet. Look through the marks below, then choose Save.</x-alert>@else<x-alert type="success">{{ $b->state === 'confirmed' ? "This upload was saved: $b->saved mark(s)." : 'This upload was discarded.' }}</x-alert>@endif
<section class="card">@if($b->state === 'preview')<div class="ba-counts">@foreach($words as $k => $label)<span class="mk-k-{{ $k }}"><b>{{ $count[$k] }}</b> {{ strtolower($label) }}</span>@endforeach</div>@endif
@if($problems)<div class="alert alert-warning"><div><strong>Left out or changed in the file</strong><ul>@foreach($problems as $x)<li>{{ ucfirst($x) }}</li>@endforeach</ul></div></div>@endif
@foreach($grid as $sid => $people)<h2>{{ $names[$sid] }}</h2><div class="mk-wrap"><table class="mk-grid mk-check"><thead><tr><th class="mk-who">Learner</th>@foreach($scheme['components'] as $c)<th class="mk-col">{{ $c['name'] }} <small>/{{ App\Marks::num($c['max']) }}</small></th>@endforeach</tr></thead><tbody>
@foreach($people as $pid => $cells)@php $p = $roster[$pid] ?? null; @endphp<tr><td class="mk-who"><strong>{{ $p ? "$p->surname, $p->first_name" : 'Learner '.$pid }}</strong></td>@foreach($scheme['components'] as $c)@php $x = $cells[$c['code']] ?? null; @endphp<td class="mk-col">@if($x)<span class="mk-cell mk-k-{{ $x['kind'] }}"><b>{{ $x['new'] }}</b><small @if($b->state !== 'preview' && $x['kind'] === 'same') hidden @endif>{{ $x['kind'] === 'changed' ? 'was '.$x['old'] : $words[$x['kind']] }}</small></span>@if($x['why'])<small class="mk-why">{{ $x['why'] }}</small>@endif @else<span class="muted">-</span>@endif</td>@endforeach</tr>@endforeach</tbody></table></div>@endforeach
@if(! $grid)<x-empty icon="inbox" title="No marks in the file">The file has no marks to save.</x-empty>@endif
@if($b->state === 'preview')<form method="post" class="ba-foot">@csrf<span class="muted">@if($count['invalid']){{ $count['invalid'] }} refused {{ Str::plural('mark', $count['invalid']) }} will not be saved. Correct them in the file and upload it again, or type them.@endif</span><span class="page-actions"><button class="btn btn-secondary" name="action" value="discard">Discard</button><button class="btn btn-success" name="action" value="confirm" @disabled(! $save)><x-icon name="check"/>Save {{ $save }} {{ Str::plural('mark', $save) }}</button></span></form>@endif
</section>
@endsection
