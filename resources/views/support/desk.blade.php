@extends('layout')
@section('title', 'Customer service')
@section('body')
<link rel="stylesheet" href="/chat.css"><script defer src="/chat.js"></script>
<x-page-header title="Customer service" subtitle="Answer everyone who writes from the website and the portal.">

</x-page-header>
@unless($enabled)<x-alert type="warning">The chat is switched off, so nobody can start a chat now.</x-alert>@endunless
<div class="wd wc" data-desk="{{ json_encode($data) }}">
<div class="wd-side"><div class="wd-top"><input type="search" class="wd-find" placeholder="Search a name, phone or user ID" aria-label="Search chats" autocomplete="off">
<div class="wd-tabs">@foreach(App\SupportDesk::TABS as $k => $t)<button type="button" data-tab="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $t }}@if($k !== 'closed')<span class="wc-count" hidden></span>@endif</button>@endforeach</div></div>
<div class="wd-list" aria-label="Chats"></div></div>
<div class="wd-thread"></div>
</div>
@endsection
