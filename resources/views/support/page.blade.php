@extends('layout')
@section('title', $s['title'])
@section('body')
@if($open)
<link rel="stylesheet" href="/chat.css"><script defer src="/chat.js"></script>
<div class="wc-box" data-chat="page" data-title="{{ $s['title'] }}"><noscript><x-alert type="danger">The chat needs JavaScript. Turn it on in your browser, or use the contact page.</x-alert></noscript></div>
@else
<x-card><x-empty icon="inbox" title="The chat is closed">{{ ($impersonation ?? null) ? 'Return to your own account to use the chat.' : 'Please use the contact page of the website.' }}</x-empty></x-card>
@endif
@guest<p><a href="/">&larr; Public website</a> &middot; <a href="/login">Sign in</a></p>@endguest
@endsection
