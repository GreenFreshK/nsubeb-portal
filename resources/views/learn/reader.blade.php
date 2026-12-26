@extends('layout')
@section('title', $f->name)
@section('body')
{{-- A PDF lesson file read inside the portal (owner decision, 26 December 2026): pages are drawn on the screen, with no download. --}}
<div id="book" class="bk bk-lesson" data-id="lf-{{ $f->id }}" data-file="/learn/file/{{ $f->id }}" data-reader>
<header class="bk-bar"><a class="ln-back" href="{{ $back }}"><x-icon name="arrow-left"/><span>{{ preg_replace('/\.pdf$/i', '', $f->name) }}</span></a>
<div class="bk-tools"><button type="button" class="icon-btn" data-turn="-1" aria-label="Page before"><x-icon name="arrow-left"/></button><label><span class="sr-only">Page</span><input id="book-at" type="number" min="1" value="1" inputmode="numeric"></label><span>of <b id="book-all">-</b></span><button type="button" class="icon-btn" data-turn="1" aria-label="Next page"><x-icon name="arrow-right"/></button>
<button type="button" class="icon-btn" data-zoom="-0.2" aria-label="Smaller"><b aria-hidden="true">A-</b></button><button type="button" class="icon-btn" data-zoom="0.2" aria-label="Larger"><b aria-hidden="true">A+</b></button></div></header>
<p class="bk-keep muted"><x-icon name="shield"/>This learning material stays inside the portal. You can read it here, also without internet once it is downloaded for offline use.</p>
<p id="book-say" class="notice" role="status">Opening…</p><div class="bk-room"><div id="book-pages"></div></div></div>
<script type="module" src="/book.js"></script>
@endsection
