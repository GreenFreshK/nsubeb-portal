@extends('layout')
@section('title', 'Support team')
@section('body')
<link rel="stylesheet" href="/chat.css">
<x-page-header title="Support team" subtitle="The KEMIS people who answer chats. They see customer service and nothing else in the portal."/>
@if($shown)<x-alert type="success">{{ $shown['words'] }}</x-alert>
@isset($shown['password'])<x-card><h2>Write this down now</h2><p class="muted">The password is shown once. Give it to the person yourself. They can change it under My account.</p><div class="wd-secret"><span>Email<br><code>{{ $shown['login'] }}</code></span><span>Password<br><code>{{ $shown['password'] }}</code></span><span>Sign in at<br><code>{{ url('/kemis') }}</code></span></div></x-card>@endisset
@endif
<x-card><h2>Team</h2>
@if($rows->isEmpty())<x-empty icon="users" title="Nobody yet">Add the first person below.</x-empty>@else
<div class="table-wrap plain"><table><thead><tr><th>Name</th><th>Email</th><th>Work</th><th>Open chats</th><th>Last at the desk</th><th>Actions</th></tr></thead><tbody>
@foreach($rows as $u)<tr><td>{{ $u->name }}@unless($u->active)<br><small class="muted">Cannot sign in</small>@endunless</td><td>{{ $u->email }}</td><td>{{ App\SupportDesk::ROLES[$u->role] }}</td><td>{{ $u->open }}</td><td>{{ $u->seen ? \Illuminate\Support\Carbon::parse($u->seen)->timezone('Africa/Lagos')->format('j M Y, H:i') : 'Never' }}</td>
<td>@if($u->id !== auth()->id())<div class="wd-rowform">
<form method="post" action="/support/team">@csrf<input type="hidden" name="user" value="{{ $u->id }}"><button class="btn btn-secondary btn-sm" name="action" value="password" data-confirm="Give {{ $u->name }} a new password? The old one stops working.">New password</button></form>
<form method="post" action="/support/team">@csrf<input type="hidden" name="user" value="{{ $u->id }}"><button class="btn btn-secondary btn-sm" name="action" value="{{ $u->active ? 'stop' : 'start' }}">{{ $u->active ? 'Stop access' : 'Give access again' }}</button></form></div>@else<small class="muted">You</small>@endif</td></tr>@endforeach
</tbody></table></div>@endif</x-card>
<x-card><h2>Add a person</h2><form method="post" action="/support/team">@csrf<input type="hidden" name="action" value="add"><div class="wd-grid"><label>Full name<input name="name" maxlength="120" value="{{ $shown ? '' : old('name') }}" required></label><label>Email<input type="email" name="email" maxlength="254" value="{{ $shown ? '' : old('email') }}" required></label><label>Work<select name="role">@foreach(App\SupportDesk::ROLES as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></label></div><button class="btn"><x-icon name="user-plus"/>Add and show the password</button></form></x-card>
@endsection
