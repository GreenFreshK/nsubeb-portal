@extends('layout')
@section('title', $m->subject)
@section('body')
@php $draft = $m->state === 'draft'; $waiting = ($states['waiting'] ?? 0) + ($states['sending'] ?? 0); $bad = $states['failed'] ?? 0; $all = $states->sum(); $sentLine = $draft ? '' : 'Sent '.\Illuminate\Support\Carbon::parse($m->sent_at)->timezone('Africa/Lagos')->format('j M Y, g:i a').' by '.$m->writer; @endphp
<script defer src="/mail.js?v=2"></script>
<x-page-header :title="$draft ? 'Look at it, then send' : $m->subject" :subtitle="$draft ? $m->subject : $sentLine">@if($draft)<x-button :href="'/mail/write/'.$m->id" variant="secondary" icon="pencil">Change it</x-button>@else<x-button :href="'/mail/write/'.$m->id" variant="secondary" icon="copy">Use it again</x-button>@endif<x-button href="/mail" variant="secondary" icon="inbox">All messages</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
@if($draft && preg_match_all('/\[[A-Za-z][^\]\[]{2,80}\]/', App\RichText::plain($m->subject.' '.$m->body), $open))<x-alert type="warning"><strong>Not filled in yet:</strong> {{ implode(' ', array_slice(array_unique($open[0]), 0, 8)) }}</x-alert>@endif
@if(session('why'))<x-alert type="warning">{{ session('why') }} The emails that are left wait and go out later.</x-alert>@endif
<div class="ml-two"><section class="card ml-seen"><div class="ml-sizes"><button type="button" class="btn btn-sm" data-size="wide">Computer</button> <button type="button" class="btn btn-secondary btn-sm" data-size="phone">Phone</button></div>
<p class="ml-subject"><small class="muted">Subject</small> <strong>{{ $m->subject }}</strong></p><iframe src="/mail/{{ $m->id }}/view" title="The email" class="ml-frame"></iframe></section>
<aside>
<section class="card"><h2>Who gets it</h2><p class="ml-who"><strong>{{ $to }}</strong></p>
@if($draft)<dl class="sr-facts"><div><dt>Staff</dt><dd>{{ number_format($n['people']) }}</dd></div><div><dt>With an email that works</dt><dd>{{ number_format($n['reached']) }}</dd></div><div><dt>Emails to send</dt><dd>{{ number_format($n['emails']) }}</dd></div></dl>
<p class="muted">Everybody also finds it in the portal under "Messages"{{ $n['people'] > $n['reached'] ? ', including the '.number_format($n['people'] - $n['reached']).' without an email that works' : '' }}.</p>
@unless($ready)<x-alert type="warning">Brevo is not set up yet, so it will only appear in the portal.@if($manage) <a href="/mail/settings">Email settings</a>@endif</x-alert>@endunless
<form method="post" action="/mail/{{ $m->id }}">@csrf<button class="btn btn-success ml-send" name="action" value="send" data-confirm="Send this message to {{ number_format($n['people']) }} staff ({{ $to }})? It cannot be called back." data-yes="Send now" @disabled(! $n['people'])><x-icon name="send"/>Send to {{ number_format($n['people']) }} staff</button></form>
@else<dl class="sr-facts"><div><dt>Staff</dt><dd>{{ number_format($m->people) }}</dd></div><div><dt>Opened in the portal</dt><dd>{{ number_format($opened) }}</dd></div><div><dt>Emails handed to Brevo</dt><dd>{{ number_format($states['sent'] ?? 0) }}</dd></div>@if($bad)<div><dt>Not sent</dt><dd>{{ number_format($bad) }}</dd></div>@endif</dl>
@if($waiting)<div id="ml-going" data-url="/mail/{{ $m->id }}"><p><strong data-left>{{ number_format($waiting) }}</strong> emails are still going out.</p><progress max="{{ $all }}" value="{{ $all - $waiting }}"></progress><p class="muted" data-why></p></div>@endif @endif</section>
@if($draft)<section class="card"><h2>Try it first</h2><form method="post" action="/mail/{{ $m->id }}">@csrf<label>Send a test to<input type="email" name="address" maxlength="190" value="{{ old('address', $mine) }}" placeholder="you@gmail.com" required></label><button class="btn btn-secondary" name="action" value="test" @disabled(! $ready)><x-icon name="send"/>Send a test</button></form></section>
<form method="post" action="/mail/{{ $m->id }}">@csrf<button class="btn btn-secondary" name="action" value="delete" data-confirm="Delete this draft?" data-yes="Delete"><x-icon name="trash-2"/>Delete the draft</button></form>@endif
@if($failed->isNotEmpty())<section class="card"><h2>Not sent</h2><ul class="ml-failed">@foreach($failed as $x)<li><strong>{{ $x->first_name }} {{ $x->surname }}</strong> <small>{{ $x->address }}</small><br><small class="muted">{{ $x->reason }}</small></li>@endforeach</ul>@if($bad > 50)<p class="muted">and {{ number_format($bad - 50) }} more</p>@endif
<form method="post" action="/mail/{{ $m->id }}">@csrf<button class="btn btn-secondary" name="action" value="again" @disabled(! $ready)><x-icon name="send"/>Send these again</button></form></section>@endif
</aside></div>
@endsection
