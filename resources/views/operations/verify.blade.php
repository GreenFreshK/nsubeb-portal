@extends('layout')
@section('title','Card verification')
@section('body')
<h1>Card verification</h1>
<section class="card verify-{{ $status }}" aria-live="polite">
<h2>@switch($status)@case('valid')Valid card @break @case('expired')Expired card @break @case('revoked')Revoked card @break @case('replaced')Replaced card, no longer valid @break @default Card not recognised @endswitch</h2>
<p>Issued by {{ $brand }}.</p>
@if($public)<p>Card {{ $public['number'] }} / {{ $public['kind'] }} / valid until {{ $public['valid_until'] }}@if($public['initials']) / holder {{ $public['initials'] }}@endif</p>@endif
@if($status !== 'valid')<p>Do not accept this card as proof of identity. Contact the issuing school or office.</p>@endif
</section>
@if($detail)<h2>Authorised detail</h2>@include('operations.card-svg',['p'=>$detail])@else<p><small>Signed-in officers with card access can see full details.</small></p>@endif
@endsection
