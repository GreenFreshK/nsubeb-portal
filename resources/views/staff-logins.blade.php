@extends('layout')
@section('title', 'Staff logins')
@section('body')
<x-page-header title="Staff logins" subtitle="Staff sign in with a user ID, which never changes, and a password.">
@if($school && $rows->total())<a class="btn" href="/staff/logins/cards?school={{ $school->id }}"><x-icon name="printer"/>Print login cards</a>@endif
</x-page-header>
@if($errors->any())<x-alert type="danger">{{ $errors->first() }}</x-alert>@endif

@if($decide)<section class="card ll-rule"><div><h2>Who may change staff passwords?</h2><p class="muted">{{ $open ? 'Headquarters, LGEA offices and schools, each for their own staff.' : 'Only headquarters. Staff can always choose their own under Password.' }}</p></div>
<form method="post" action="/staff/logins">@csrf<input type="hidden" name="action" value="policy"><input type="hidden" name="open" value="{{ $open ? 0 : 1 }}"><button class="btn {{ $open ? 'btn-secondary' : 'btn-success' }}">{{ $open ? 'Keep for headquarters only' : 'Let schools change them too' }}</button></form></section>@endif

<x-card><form method="get" class="ll-filter">
@if($schools->count() > 1)<label>School or office<select name="school" data-searchable data-autosubmit><option value="">Choose a school or office</option>@foreach($schools->groupBy('lgea') as $lgea => $list)<optgroup label="{{ $lgea ?: 'Other' }}">@foreach($list as $s)<option value="{{ $s->id }}" @selected($school?->id === $s->id)>{{ $s->name }}</option>@endforeach</optgroup>@endforeach</select></label>@endif
@if($school)<label>Search<input name="q" value="{{ $q }}" maxlength="80" placeholder="Name or user ID"></label>@endif
<button class="btn btn-secondary"><x-icon name="search"/>Show</button></form></x-card>

@if($without)<section class="card ll-rule"><div><h2>{{ $without }} staff cannot sign in with a user ID yet</h2><p class="muted">They were added before logins were made automatically.</p></div>
<form method="post" action="/staff/logins">@csrf<input type="hidden" name="school" value="{{ $school->id }}"><button class="btn btn-success" name="action" value="make"><x-icon name="key-round"/>Make their logins</button></form></section>@endif

@if(! $school)
<x-card><x-empty icon="school" title="Choose a school or office">Pick one above to see the logins of its staff.</x-empty></x-card>
@elseif(! $rows->total())
<x-card><x-empty icon="users" title="No logins found">Add staff first, or clear the search.</x-empty></x-card>
@else
<x-card>
<div class="table-wrap plain"><table><thead><tr><th>#</th><th>Name</th><th>Designation</th><th>User ID</th><th>Email addresses</th><th>Password</th><th class="right">Change</th></tr></thead><tbody>
@foreach($rows as $p)<tr><td class="num">{{ $rows->firstItem() + $loop->index }}</td><td><a href="/staff/{{ $p->id }}"><strong>{{ $p->surname }}, {{ $p->first_name }} {{ $p->middle_name }}</strong></a></td><td>{{ $p->designation ?? $p->work }}</td><td><span class="id-chip">{{ $p->username }}</span></td>
<td>{{ $p->board ?? 'Not made yet' }}<br><small class="muted">{{ $p->own ?? 'No email of their own yet' }}</small></td>
<td>@if($p->password)<details class="ll-secret"><summary>Show</summary><code>{{ $p->password }}</code></details>@else<span class="muted">{{ $p->more ? 'Officer, not shown' : 'Chosen by the person' }}</span>@endif</td>
<td class="right">@if($addresses)<button type="button" class="btn btn-secondary btn-sm" data-open="ad-{{ $p->id }}"><x-icon name="pencil"/>Address</button> @endif @if($p->change)<button type="button" class="btn btn-secondary btn-sm" data-open="pw-{{ $p->id }}"><x-icon name="key-round"/>New password</button>@endif</td></tr>@endforeach
</tbody></table></div>
<div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }}</span><x-pagination :rows="$rows"/></div>
</x-card>
@foreach($rows as $p)@if($addresses)<x-modal :id="'ad-'.$p->id" :title="'Board address of '.$p->first_name.' '.$p->surname"><form method="post" action="/staff/logins">@csrf<input type="hidden" name="action" value="address"><input type="hidden" name="person" value="{{ $p->id }}">
<label>Part before &#64;{{ $domain }}<input name="address" maxlength="60" required autocapitalize="none" spellcheck="false" value="{{ Str::before((string) $p->board, '@') }}"></label><p class="muted">Change it only to correct a spelling. The old address is never given to anybody else.</p>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save address</x-button></div></form></x-modal>@endif
@if($p->change)<x-modal :id="'pw-'.$p->id" :title="'New password for '.$p->first_name.' '.$p->surname"><form method="post" action="/staff/logins">@csrf<input type="hidden" name="action" value="change"><input type="hidden" name="person" value="{{ $p->id }}">
<label>Password <small class="muted">(leave empty and the portal makes one)</small><input name="password" minlength="8" maxlength="30" autocomplete="off"></label><p class="muted">The old password stops working at once.</p>
<div class="bh-foot"><x-button type="button" variant="secondary" data-close>Cancel</x-button><x-button icon="check">Save password</x-button></div></form></x-modal>@endif @endforeach
@endif
@endsection
