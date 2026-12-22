@extends('layout')
@section('title','My card')
@section('body')
@include('education.nav')
<h1>My identity card</h1>
@if($card)
@include('operations.card-svg',['p'=>$card])
<p class="card">Status: {{ App\Cards::status($card->card) }}. The QR code opens the public verification page, which shows only the card status and validity.</p>
@else<p class="card">No active card has been issued to you. Ask your school or office administrator.</p>@endif
@endsection
