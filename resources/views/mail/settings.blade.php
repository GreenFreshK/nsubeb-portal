@extends('layout')
@section('title', 'Email settings')
@section('body')
@php $v = fn ($name, $key) => old($name, App\Mailer::setting($key)); $on = fn ($name, $key) => old('_token') ? (bool) old($name) : App\Mailer::setting($key) === '1'; @endphp
<x-page-header title="Email settings" subtitle="Who the emails come from, the Board addresses of staff, and the emails the portal sends by itself."><x-button href="/mail" variant="secondary" icon="inbox">Messages to staff</x-button></x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif
<x-alert :type="$key ? 'success' : 'warning'">{{ $key ? 'The Brevo key is in place.' : 'There is no Brevo key yet. Put it in the .env file of the server, after BREVO_API_KEY=, and nowhere else.' }}</x-alert>
<form method="post" action="/mail/settings">@csrf
<x-card><h2>Sender</h2><div class="grid"><label>Name of the sender<input name="sender_name" maxlength="60" required value="{{ $v('sender_name', 'sender_name') }}"></label>
<label>Address of the sender<input type="email" name="sender_address" maxlength="190" value="{{ $v('sender_address', 'sender_address') }}" placeholder="info&#64;nsubeb.com"><small class="muted">It must be confirmed in Brevo first.</small></label>
<label>Answers go to <small class="muted">(empty = the sender)</small><input type="email" name="reply_to" maxlength="190" value="{{ $v('reply_to', 'reply_to') }}"></label></div></x-card>
<x-card><h2>Board addresses of staff</h2><div class="grid"><label>Domain<input name="domain" maxlength="100" required value="{{ $v('domain', 'domain') }}"><small class="muted">New staff get first.surname at this domain. Addresses already given stay as they are.</small></label></div>
<label class="ml-tick"><input type="checkbox" name="live" value="1" @checked($on('live', 'live'))><span><strong>The mailboxes of these addresses work</strong><small class="muted">Tick this only after the mailboxes were made at the host. Before that, emails go to the person's own address only.</small></span></label></x-card>
<x-card><h2>Bottom of every email</h2><label>Rights of the Board<textarea name="rights" rows="3" maxlength="600" required>{{ $v('rights', 'rights') }}</textarea><small class="muted">{year} becomes the year. The logo, colours, address and phone come from the public website.</small></label></x-card>
@foreach(App\Mailer::AUTO as $code => [$name, $moment, $button, $marks])<x-card><div class="card-header"><div><h2>{{ $name }}</h2><span class="sub">Sent {{ $moment }}</span></div><a class="btn btn-secondary btn-sm" href="/mail/settings/{{ $code }}" target="_blank" rel="noopener"><x-icon name="eye"/>See it</a></div>
@if($code !== 'reset')<label class="ml-tick"><input type="checkbox" name="{{ $code }}_on" value="1" @checked($on($code.'_on', "$code.on"))><span><strong>Send this email</strong></span></label>@endif
<label>Subject<input name="{{ $code }}_subject" maxlength="150" required value="{{ $v($code.'_subject', "$code.subject") }}"></label><label>Text<textarea name="{{ $code }}_body" rows="8" maxlength="4000" required>{{ $v($code.'_body', "$code.body") }}</textarea></label>
<p class="muted">The portal fills in: @foreach($marks as $x)<code>{{ '{'.$x.'}' }}</code> @endforeach</p></x-card>@endforeach
<button class="btn"><x-icon name="check"/>Save</button></form>
@endsection
