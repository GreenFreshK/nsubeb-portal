@extends('layout')
@section('title', 'Messages')
@section('body')
<x-page-header title="Messages" subtitle="What the Board and your office sent to you."/>
<x-card>@if($rows->isEmpty())<x-empty icon="inbox" title="No messages yet">Messages from the Board appear here.</x-empty>@else
<ul class="ml-inbox">@foreach($rows as $m)<li><a href="/messages/{{ $m->id }}" class="{{ $m->read_at ? '' : 'new' }}"><span><strong>{{ $m->subject }}</strong>@unless($m->read_at) <span class="pill pill-current">New</span>@endunless<small>{{ $m->place }}. {{ App\RichText::plain(str_replace(['{name}', '{first_name}'], auth()->user()->name, $m->body), 110) }}</small></span><time>{{ \Illuminate\Support\Carbon::parse($m->sent_at)->timezone('Africa/Lagos')->format('j M Y, g:i a') }}</time></a></li>@endforeach</ul><x-pagination :rows="$rows"/>@endif</x-card>
@endsection
