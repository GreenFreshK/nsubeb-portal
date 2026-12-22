@extends('layout')
@section('title', $m->subject)
@section('body')
@php $about = $m->place.', '.\Illuminate\Support\Carbon::parse($m->sent_at)->timezone('Africa/Lagos')->format('j M Y, g:i a'); @endphp
<x-page-header :title="$m->subject" :subtitle="$about"><x-button href="/messages" variant="secondary" icon="inbox">All messages</x-button></x-page-header>
<section class="card ml-seen"><iframe src="/messages/{{ $m->id }}/view" title="{{ $m->subject }}" class="ml-frame"></iframe></section>
@endsection
