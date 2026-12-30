@extends('layout')
@section('title', $x->title)
@section('body')
<article class="ln">@include('learn._item')
<div class="card">@if($player)<div class="vd-frame">@if(App\Bunny::direct($x->video_id))<video id="video-frame" src="{{ $player }}" data-root="{{ App\Impersonation::active() ? '' : $x->root_id }}" title="{{ $x->title }}" controls playsinline preload="metadata"></video>@else<iframe id="video-frame" src="{{ $player }}" data-root="{{ App\Impersonation::active() ? '' : $x->root_id }}" title="{{ $x->title }}" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif</div>
<div id="video-progress" class="ln-bar"><progress max="100" value="{{ $p->percent }}" aria-label="Watched"></progress><span>{{ $p->completed_at ? 'Watched. Well done!' : $p->percent.'% watched' }}</span></div>@if(! $p->completed_at)<p class="muted">Watch {{ $need }}% to finish it.</p>@endif
<script defer src="/vendor/playerjs/player-0.1.0.min.js"></script><script defer src="/lesson.js?v={{ filemtime(public_path('lesson.js')) }}"></script>
@else<x-empty icon="video" title="The video is not ready yet">Read the words below for now. Come back later for the video.</x-empty>@endif
<div class="rich ln-body">{!! $x->body !!}</div>@if($x->transcript)<details @if(! $player) open @endif><summary>Read the words of the video</summary><p>{!! nl2br(e($x->transcript)) !!}</p></details>@endif</div>
@include('learn._after')</article>
@include('questions._math')
@endsection
