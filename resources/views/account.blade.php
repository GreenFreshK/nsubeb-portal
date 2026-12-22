@extends('layout')
@section('title','My account')
@section('body')
@include('education.nav')
<h1>My account</h1>
@php $me = App\Ops::me(); $me = $me?->kind === 'staff' ? $me : null; @endphp
<section class="card"><p>{{ auth()->user()->name }} &middot; {{ auth()->user()->username ?? auth()->user()->email }}</p>
@if($me)<dl class="sr-facts"><div><dt>Your Board email</dt><dd>{{ App\StaffEmail::board((int) $me->id) ?? 'Not made yet' }}</dd></div><div><dt>Your own email</dt><dd>{{ $me->email ?? 'Not added yet' }}</dd></div></dl><p class="muted">You can sign in with either one, or with your user ID. {{ $me->email ? 'A forgotten password is recovered by email.' : 'Add your own email so that you can recover a forgotten password.' }}</p><a class="btn btn-secondary" href="/my-profile#personal"><x-icon name="pencil"/>{{ $me->email ? 'Change my own email' : 'Add my own email' }}</a>@endif</section>
@if(App\LearnerLogin::version(auth()->id()) !== null)
<section class="card"><p>Your user ID stays the same for as long as you are in school. If you need a new password, ask your school.</p></section>
@else
@php $least = App\StaffLogin::simple(auth()->id()) ? 8 : 14; @endphp
<form class="card" method="post" action="/account/password">@csrf<h2>Change password</h2>
<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
<label>New password (at least {{ $least }} characters)<input type="password" name="password" required minlength="{{ $least }}" autocomplete="new-password"></label>
<label>Repeat new password<input type="password" name="password_confirmation" required minlength="{{ $least }}" autocomplete="new-password"></label>
<button>Change password</button></form>
@endif
@endsection
