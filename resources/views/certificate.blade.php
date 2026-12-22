@extends('layout')
@section('title', 'Certificate')
@section('body')
<x-page-header :title="$body->name" :subtitle="$body->title.' · '.$body->stage.' · '.$body->session">
@if($c->live)<x-button href="/certificates/pdf?ids[]={{ $c->id }}" variant="success" icon="printer">Download (PDF)</x-button>@endif
</x-page-header>
@if($c->live)
<figure class="ct-sheet"><img src="/certificates/{{ $c->id }}/image" width="840" height="1188" alt="{{ $body->title }} of {{ $body->name }}, {{ $body->school }}, {{ $body->session }}, number {{ $c->number }}"></figure>
<p class="muted">Anybody can check this certificate by scanning its QR code, or by typing the code under the barcode at <a href="/verify">the check page</a>.</p>
@else<x-alert type="warning">Certificate {{ $c->number }} is no longer valid{{ $c->state === 'replaced' ? ', because a newer one replaced it' : '' }}.</x-alert>@endif
@endsection
