@extends('layout')
@section('title', 'Enrolment charts')
@section('body')
@php $q = http_build_query($query); $C = App\Reports\EnrolmentCharts::class; @endphp
<x-page-header title="Enrolment charts" :subtitle="$c['place'].' · '.$c['session']">
<x-button href="/enrolment?{{ $q }}" variant="secondary" icon="list-checks">See the numbers</x-button>
<x-button href="/enrolment/trends?{{ $q }}" variant="secondary" icon="trending-up">Compare sessions</x-button>
<details class="menu ch-sizes" data-menu><summary class="btn"><x-icon name="printer"/>Download poster<x-icon name="chevron-down"/></summary><div class="menu-panel">@foreach($C::SIZES as $size => [$label])<a href="/enrolment/poster?{{ $q }}&size={{ $size }}"><x-icon name="download"/>{{ $label }}</a>@endforeach</div></details>
</x-page-header>
@include('enrolment-filter', ['path' => '/enrolment/charts'])
<div class="ch-place"><strong>{{ $c['place'] }}</strong><span>{{ $c['session'] }}</span></div>
@if($figures['waiting'])<x-alert type="warning">Not in these charts yet: {{ number_format($figures['waiting']) }} {{ Str::plural('learner', $figures['waiting']) }} from an earlier session without a promotion decision.</x-alert>@endif
<section class="en-figures" aria-label="Enrolment figures">
@foreach([['Learners', 'total', ''], ['Male', 'male', 'en-male'], ['Female', 'female', 'en-female'], ['Orphans', 'orphans', ''], ['Repeaters', 'repeaters', ''], ['Dropouts', 'dropouts', '']] as [$label, $k, $tone])<div class="en-figure {{ $tone }}"><span>{{ $label }}</span><strong>{{ number_format($figures[$k]) }}</strong></div>@endforeach
</section>
<section class="card ch-card"><h2>Share of learners by {{ $c['by'] }}</h2><div class="ch-wrap ch-wide">{!! $C::svg($C::share($c['areas'], 1000, 430, 16), 1000, 430, 'Share of learners by '.$c['by']) !!}</div></section>
<div class="ch-grid ch-third">
<section class="card ch-card"><h2>Gender</h2><div class="ch-wrap">{!! $C::svg($C::gender($figures['male'], $figures['female'], 380, 420, 17), 380, 420, 'Male '.number_format($figures['male']).', female '.number_format($figures['female'])) !!}</div></section>
<section class="card ch-card"><h2>Age and gender</h2><p class="muted">Worked out from each date of birth, as at {{ date('j F Y', strtotime($day)) }}.</p><div class="ch-wrap">{!! $C::svg($C::ages($c['ages'], $figures['noage'], 760, 400, 15), 760, 400, 'Male and female learners of each age, side by side') !!}</div></section>
</div>
<section class="card ch-card"><h2>Repeaters and dropouts by {{ $c['by'] }}</h2><div class="ch-wrap ch-wide">{!! $C::svg($C::losses($c['areas'], 1000, 380, 16), 1000, 380, 'Repeaters and dropouts by '.$c['by']) !!}</div></section>
<div class="ch-tip" id="ch-tip" role="status" hidden></div>
<script defer src="/charts.js"></script>
@endsection
