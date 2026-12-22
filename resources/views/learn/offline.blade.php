@extends('layout')
@section('title', 'Practice without internet')
@section('body')
{{-- The questions come from this device. They were sent without their answers; the portal marks the practice later. --}}
<div class="cbt-hide"><x-page-header title="Practice without internet" subtitle="Your answers stay on this device. You see your score when you are connected."><x-button href="/offline" variant="secondary" icon="package">Use without internet</x-button></x-page-header>
@include('learn._tabs')</div>
<p id="pr-note" class="notice" role="status" hidden></p><div id="pr-list"></div><div id="pr-stage" hidden></div>
<template id="pr-frame"><div class="cbt"><form>
<header class="cbt-head"><div class="cbt-name"><strong data-name></strong><small data-subject></small></div><p class="cbt-time" role="timer" aria-label="Time left"><x-icon name="clock"/><b id="cbt-clock"></b></p>
<span class="cbt-count"><b id="cbt-done">0</b> of <span data-all></span> answered</span><small id="cbt-state" class="cbt-state" role="status" aria-live="polite"></small></header>
<p class="cbt-say" data-say></p><div class="cbt-body"><div class="cbt-main"><div class="cbt-move"><button type="button" class="btn btn-secondary" data-prev><x-icon name="arrow-left"/>Back</button><button type="button" class="btn" data-next>Next<x-icon name="chevron-right"/></button></div></div>
<aside class="card cbt-side"><h2>Questions</h2><div class="cbt-grid"></div><p class="cbt-legend"><span class="is-done">Answered</span><span class="is-flag">Flagged</span></p><p class="cbt-keys muted">Keys: A to E answer, arrows move.</p><button type="button" class="btn btn-success" data-hand><x-icon name="check"/>Hand in</button></aside></div></form>
<dialog id="cbt-hand" aria-labelledby="cbt-hand-title"><div class="modal-head"><h2 id="cbt-hand-title">Hand in the practice?</h2></div><div class="modal-body"><p data-words></p></div><div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Go back</button><button type="button" class="btn btn-success" data-yes>Hand in</button></div></dialog></div></template>
@include('questions._math')<script defer src="/cbt.js"></script><script defer src="/practice.js"></script>
@endsection
