@extends('layout')
@section('title', 'Check the scanned marks')
@section('body')
@php $how = ['code' => 'Line code', 'id' => 'Learner ID', 'name' => 'Name only', 'none' => 'Not matched']; $open = $b->state === 'preview'; @endphp
<x-page-header title="Check the scanned marks" :subtitle="$subject->name.' · '.$class->name.' · '.$term->name"><x-button href="{{ $back }}" variant="secondary" icon="arrow-left">Back</x-button></x-page-header>
@if($errors->any())<x-alert type="danger"><div><strong>Not saved yet</strong>@foreach($errors->all() as $words)<div>{{ $words }}</div>@endforeach</div></x-alert>@endif
@if($open)<x-alert type="info">Nothing has been saved yet. Compare each line with the photo. {{ $low ? "$low ".Str::plural('place', $low).' in orange need your eye: correct the mark, or tick it when it is right.' : 'Every mark was read clearly.' }}</x-alert>@else<x-alert type="success">{{ $b->state === 'confirmed' ? "This sheet was saved: $b->saved mark(s)." : 'This sheet was discarded.' }}</x-alert>@endif
<form method="post" class="mk-scan">@csrf
<section class="card mk-photo"><h2>The sheet</h2><a href="/marks/batch/{{ $b->id }}/image" target="_blank"><img src="/marks/batch/{{ $b->id }}/image" alt="The scanned mark sheet"></a></section>
<section class="card"><h2>What was read</h2>
@if($payload['other'])<div class="alert alert-warning"><label class="check"><input type="checkbox" name="other" value="1" @checked(old('other'))> The sheet code was read as {{ $payload['other'] }}, which is for another class or subject. Tick to confirm that this is the right sheet.</label></div>@endif
<div class="mk-wrap"><table class="mk-grid mk-check"><thead><tr><th class="mk-who">Learner</th>@foreach($scheme['components'] as $c)<th class="mk-col">{{ $c['name'] }} <small>/{{ App\Marks::num($c['max']) }}</small></th>@endforeach</tr></thead><tbody>
@foreach($payload['rows'] as $i => $row)@php $chosen = old("row.$i.person", $row['person'] ?: ''); $unsure = in_array($row['how'], ['name', 'none'], true); @endphp<tr><td class="mk-who {{ $unsure ? 'mk-low' : '' }}">
<select name="row[{{ $i }}][person]" data-plain aria-label="Learner on line {{ $i + 1 }}" @disabled(! $open)><option value="">Choose the learner</option><option value="skip" @selected($chosen === 'skip')>Leave this line out</option>@foreach($people as $p)<option value="{{ $p->id }}" @selected((string) $chosen === (string) $p->id)>{{ $p->surname }}, {{ $p->first_name }}</option>@endforeach</select>
<small>On the paper: {{ $row['name'] ?: 'no name' }} · {{ $how[$row['how']] }}</small>@if($row['how'] === 'name' && $open)<label class="check"><input type="checkbox" name="ok[{{ $i }}][person]" value="1" @checked(old("ok.$i.person"))> Right learner</label>@endif</td>
@foreach($scheme['components'] as $c)@php $x = $row['cells'][$c['code']]; $was = App\Marks::show($now[$row['person']][$c['code']] ?? null); @endphp<td class="mk-col {{ $x['low'] ? 'mk-low' : '' }}"><input name="row[{{ $i }}][cell][{{ $c['code'] }}]" value="{{ old("row.$i.cell.{$c['code']}", $x['v']) }}" maxlength="6" data-max="{{ App\Marks::num($c['max']) }}" aria-label="{{ $c['name'] }}, line {{ $i + 1 }}" @disabled(! $open)>
@if($x['low'])<small>{{ $x['sure'] }}% sure</small>@if($open)<label class="check"><input type="checkbox" name="ok[{{ $i }}][{{ $c['code'] }}]" value="1" @checked(old("ok.$i.{$c['code']}"))> Right</label>@endif @endif @if($was !== '' && $was !== $x['v'])<small>now {{ $was }}</small>@endif</td>@endforeach</tr>@endforeach</tbody></table></div>
@if($open)<div class="ba-foot"><span class="muted">The photo is kept privately with these marks.</span><span class="page-actions"><button class="btn btn-secondary" name="action" value="discard" formnovalidate>Discard</button><button class="btn btn-success" name="action" value="confirm"><x-icon name="check"/>Save as draft</button></span></div>@endif
</section></form>
@endsection
