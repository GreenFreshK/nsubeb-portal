@extends('layout')
@section('title', $item->title)
@section('body')
<div id="book" class="bk" data-id="{{ $item->id }}" data-file="/elibrary/{{ $item->id }}/read">
<header class="bk-bar"><a class="ln-back" href="/elibrary/{{ $item->id }}"><x-icon name="arrow-left"/><span>{{ $item->title }}</span></a>
<div class="bk-tools"><button type="button" class="icon-btn" data-turn="-1" aria-label="Page before"><x-icon name="arrow-left"/></button><label><span class="sr-only">Page</span><input id="book-at" type="number" min="1" value="1" inputmode="numeric"></label><span>of <b id="book-all">-</b></span><button type="button" class="icon-btn" data-turn="1" aria-label="Next page"><x-icon name="arrow-right"/></button>
<button type="button" class="icon-btn" data-zoom="-0.2" aria-label="Smaller"><b aria-hidden="true">A-</b></button><button type="button" class="icon-btn" data-zoom="0.2" aria-label="Larger"><b aria-hidden="true">A+</b></button></div></header>
<p id="book-say" class="notice" role="status">Opening the book…</p><div class="bk-room"><div id="book-pages"></div></div></div>
<script type="module" src="/book.js"></script>
@endsection
