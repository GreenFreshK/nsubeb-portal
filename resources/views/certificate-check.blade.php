@extends('layout')
@section('title', 'Check a certificate')
@section('body')
<div class="cv-page">
<x-page-header title="Check a certificate" subtitle="Scan the QR code on the certificate, or type the code under its barcode."/>
@if($status)
<section class="card cv-result cv-{{ $status }}" aria-live="polite"><span class="cv-icon"><x-icon :name="$status === 'valid' ? 'circle-check' : 'x'" size="lg"/></span>
@if($status === 'valid')<div><h2>This certificate is genuine</h2><p>Compare these details with the paper. They must be the same.</p>
<dl><dt>Name</dt><dd>{{ $body->name }}</dd><dt>School</dt><dd>{{ $body->school }}{{ $body->lgea ? ', '.$body->lgea : '' }}</dd><dt>Certificate</dt><dd>{{ $body->title }}, {{ $body->stage }}</dd><dt>Session</dt><dd>{{ $body->session }}</dd><dt>Number</dt><dd>{{ $c->number }}</dd><dt>Given on</dt><dd>{{ $body->date }}</dd><dt>Given by</dt><dd>{{ $body->board }}</dd></dl>
@if($body->sample)<p><strong>This is sample data, not a real certificate.</strong></p>@endif</div>
@elseif($status === 'replaced')<div><h2>This certificate is no longer valid</h2><p>Number {{ $c->number }} was replaced by a newer certificate. Ask the holder for the new one.</p></div>
@elseif($status === 'cancelled')<div><h2>This certificate was cancelled</h2><p>Number {{ $c->number }} is not valid. Do not accept it. Contact {{ $body->board }}.</p></div>
@else<div><h2>No certificate has this code</h2><p>Check that you typed “{{ $code }}” correctly. If it is correct, do not accept the certificate.</p></div>@endif</section>
@endif
<x-card><form method="get" action="/verify" class="cv-form"><label>Code on the certificate<input name="code" maxlength="60" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. 7K4M-Q2XD-9HTB" required></label><button class="btn"><x-icon name="search"/>Check</button></form></x-card>
</div>
@endsection
