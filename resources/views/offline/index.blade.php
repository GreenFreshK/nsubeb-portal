@extends('layout')
@section('title', 'Use without internet')
@section('body')
<x-page-header title="Use without internet" subtitle="Keep your work on this phone or computer, and go on when there is no network."><button type="button" class="btn" data-install hidden><x-icon name="download"/>Install the app</button></x-page-header>
<div id="of" data-learner="{{ $learner ? 1 : '' }}">
@if(! $days)<x-alert type="warning">{{ App\Impersonation::active() ? 'You are viewing another account. Nothing of it can be kept on this device.' : 'Headquarters has switched off the use without internet.' }}</x-alert>@else
<noscript><x-alert type="warning">This needs JavaScript in your browser.</x-alert></noscript>
<x-alert type="warning" id="of-cannot" hidden>This browser cannot keep the portal on the device. Use Chrome, Edge, Firefox or Safari, and open the portal by its secure address (https).</x-alert>
<section class="card of-switch"><span class="bh-icon"><x-icon name="package"/></span><div><h2 id="of-title">Not switched on</h2><p id="of-state" class="muted">Switch it on only on your own device. Signing out removes everything from it, except work that is not sent yet.</p><progress id="of-bar" max="100" value="0" aria-label="Progress" hidden></progress></div>
<div class="page-actions"><button type="button" class="btn btn-success" id="of-on" hidden><x-icon name="download"/>Switch on</button><button type="button" class="btn" id="of-update" hidden><x-icon name="rotate-ccw"/>Update now</button><button type="button" class="btn btn-secondary" id="of-off" hidden>Remove from this device</button></div></section>
<section class="card" id="of-waiting" hidden><div class="card-header"><h2>Waiting to be sent</h2><button type="button" class="btn btn-sm" id="of-send"><x-icon name="send"/>Send now</button></div><ul class="of-list"></ul></section>
<section class="card"><h2>What works without internet</h2><ul class="of-can">
@if($learner)<li><x-icon name="circle-check"/><span><b>Practice tests.</b> You see your score when you are connected again.</span></li><li><x-icon name="circle-check"/><span><b>Lessons</b> of your class for this term.</span></li>@endif
@if($teacher)<li><x-icon name="circle-check"/><span><b>Marks entry</b> for your classes.</span></li><li><x-icon name="circle-check"/><span><b>Attendance.</b> Open the class, choose the day and save.</span></li><li><x-icon name="circle-check"/><span><b>Lesson notes and the diary.</b> Files need internet.</span></li>@endif
@if($library)<li><x-icon name="circle-check"/><span><b>Books</b> that you keep from the list below.</span></li>@endif
<li><x-icon name="circle-check"/><span><b>Pages you opened</b> before, as they were then.</span></li>
@if($learner && $videoDays)<li><x-icon name="circle-check"/><span><b>Videos you download.</b> Open a video in a course and choose "Download to watch without internet". It stays for up to {{ $videoDays }} {{ $videoDays === 1 ? 'day' : 'days' }}.</span></li>
<li class="is-no"><x-icon name="circle-x"/><span><b>Other videos and assessed tests</b> need internet.</span></li>@else
<li class="is-no"><x-icon name="circle-x"/><span><b>Videos{{ $learner || $teacher ? ' and assessed tests' : '' }}</b> need internet.</span></li>@endif</ul></section>
@if($learner && $videoDays)<section class="card" id="of-videos" hidden><h2>Downloaded videos</h2><ul class="of-list"></ul></section>@endif
@if($library)<section class="card" id="of-books" hidden><div class="card-header"><h2>Books</h2><button type="button" class="btn btn-sm btn-secondary" id="of-all" hidden></button></div><ul class="of-list"></ul></section>@endif
<section class="card" id="of-sent" hidden><h2>Sent</h2><ul class="of-list"></ul></section>
<section class="card"><h2>Put the app on your phone</h2><p><b>Android:</b> open the menu of Chrome and choose "Add to Home screen" or "Install app".</p><p><b>iPhone:</b> in Safari press the Share button, then "Add to Home Screen".</p><p><b>Computer:</b> press the install sign at the end of the address line in Chrome or Edge.</p></section>
@endif</div>
<script defer src="/offline-hub.js"></script>
@endsection
