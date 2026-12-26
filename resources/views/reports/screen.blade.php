@extends('layout')
@section('title', $result->title)
@section('body')
<x-page-header :title="$result->title" :subtitle="implode(' · ', array_filter([$result->filters['Term'] ?? null, isset($f['school']) ? $result->filters['School'] : (isset($f['lgea']) ? $result->filters['LGEA'] : 'All schools in your area'), $result->filters['Class'] ?? null]))">
@if($canExport)<x-export-buttons :query="$f"/>@endif
</x-page-header>
@if($tabs)<nav class="tabs" aria-label="Reports">@foreach($tabs as $url => $label)<a href="{{ $url }}?{{ http_build_query(array_intersect_key($f, array_flip(['term', 'lgea', 'school']))) }}" @if('/'.request()->path() === $url) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>@endif
<x-card><form method="get" class="ll-filter">
<label>Term<select name="term" data-plain data-autosubmit>@foreach($terms as $t)<option value="{{ $t->id }}" @selected((int) $t->id === (int) $f['term'])>{{ $t->name }}, {{ $t->session_name }}{{ $t->eligible ? ' (current)' : '' }}</option>@endforeach</select></label>
@if($schools->pluck('lgea_id')->unique()->count() > 1)<label>Local government<select name="lgea" data-plain data-autosubmit data-clears="school"><option value="">All local governments</option>@foreach($schools->unique('lgea_id') as $l)<option value="{{ $l->lgea_id }}" @selected((int) ($f['lgea'] ?? 0) === (int) $l->lgea_id)>{{ preg_replace('/ LGEA$/', '', (string) $l->lgea) }}</option>@endforeach</select></label>@endif
@if($schools->count() > 1)<label>School<select name="school" data-searchable data-autosubmit><option value="">All schools</option>@foreach($schools->when($f['lgea'] ?? null, fn ($c, $l) => $c->where('lgea_id', $l)) as $s)<option value="{{ $s->id }}" @selected((int) ($f['school'] ?? 0) === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></label>@endif
@isset($f['class'])<input type="hidden" name="class" value="{{ $f['class'] }}">@endisset
<label>Compare by<select name="by" data-plain data-autosubmit>@foreach($d->choices() as $k => $label)<option value="{{ $k }}" @selected($f['by'] === $k)>{{ $label }}</option>@endforeach</select></label>
<button class="btn btn-secondary"><x-icon name="funnel"/>Show</button></form></x-card>
@if($note)<x-alert type="info">{{ $note }}</x-alert>@endif
@if(isset($f['class']) || (isset($f['school']) && $schools->count() > 1))<p><a href="/{{ request()->path() }}?{{ http_build_query(array_filter(['term' => $f['term'], 'lgea' => $f['lgea'] ?? null, 'school' => isset($f['class']) ? $f['school'] : null])) }}"><x-icon name="arrow-left"/> Back up one step</a></p>@endif
@if(! $result->rows)<x-card><x-empty icon="chart-column" title="Nothing to show yet">There is nothing recorded for this selection.</x-empty></x-card>
@else
<section class="card"><div class="card-header"><h2>{{ $result->title }} by {{ strtolower($result->columns['name']['label']) }}</h2></div>
@if($d->about())<p class="muted">{{ $d->about() }}</p>@endif
@if(count($d->series()) > 1)<ul class="bars-legend">@foreach($d->series() as [$label, $colour])<li><i class="bars-{{ $colour }}"></i>{{ $label }}</li>@endforeach</ul>@endif
<div class="bars-wrap">{!! App\Reports\Screen::bars($d, $result->rows) !!}</div>
@if(count($result->rows) > 30)<p class="muted">The chart shows the first 30. The table has all {{ count($result->rows) }}.</p>@endif
</section>
@php $bySubject = $d->bySubject(); $heat = fn ($v) => $v === '-' ? 'heat-na' : ((float) $v <= 0 ? 'heat-0' : 'heat-'.min(5, 1 + intdiv((int) $v, 20))); @endphp
@if(count($bySubject) > 1)<section class="card"><div class="card-header"><h2>{{ $d->series()['share'][0] ?? 'Share' }} by subject</h2></div>
<div class="bars-wrap">{!! App\Reports\Screen::bars($d, array_map(fn ($n, $v) => ['name' => $n, 'share' => $v], array_keys($bySubject), $bySubject)) !!}</div></section>@endif
<section class="card">@if($bySubject)<ul class="heat-legend" aria-label="Colours of the subject columns"><li><i class="heat-0"></i>None</li><li><i class="heat-1"></i>Under 20%</li><li><i class="heat-2"></i>20 to 39%</li><li><i class="heat-3"></i>40 to 59%</li><li><i class="heat-4"></i>60 to 79%</li><li><i class="heat-5"></i>80% or more</li><li><i class="heat-na"></i>Not taken</li></ul>@endif<div class="en-table"><table><thead><tr>@foreach($result->columns as $k => $c)<th @class(['n' => $k !== 'name'])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>
@foreach($result->rows as $row)<tr>@foreach($result->columns as $k => $c)<td @class(['n' => $k !== 'name', 'heat' => !empty($c['heat']), $heat($row[$k] ?? '-') => !empty($c['heat'])]) @if(!empty($c['heat'])) title="{{ $row['name'] }}, {{ $c['label'] }}: {{ $row[$k] }}" @endif>@if($k === 'name')@if($row['_href'])<a href="{{ $row['_href'] }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif @else{{ $c['type'] === 'int' ? number_format($row[$k]) : $row[$k] }}@endif</td>@endforeach</tr>@endforeach</tbody>
<tfoot><tr>@foreach($result->columns as $k => $c)<td @class(['n' => $k !== 'name'])>{{ $k === 'name' ? 'Total' : (isset($result->totals[$k]) ? number_format($result->totals[$k]) : ($overall[$k] ?? '')) }}</td>@endforeach</tr></tfoot></table></div>
<p class="fingerprint">Fingerprint {{ $result->fingerprint }} · {{ $result->stamp() }}</p></section>
@endif
<div class="ch-tip" id="ch-tip" role="status" hidden></div>
<script defer src="/charts.js"></script>
@endsection
