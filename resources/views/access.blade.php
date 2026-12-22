@extends('layout')
@section('title','Access')
@section('body')
<a href="/dashboard">&larr; Directory</a><h1>Manage access</h1>
<details class="card"><summary>New role</summary><form method="post" action="/access/role">@csrf<label>Stable code<input required name="code"></label><label>Name<input required name="name"></label><button>Create role</button></form></details>
@foreach(['assignment'=>['user'=>$users,'role'=>$roles,'unit'=>$units],'permission'=>['role'=>$roles,'permission'=>$permissions]] as $type=>$fields)
<details class="card"><summary>Change {{ $type }}</summary>
<p>Platform administrator and access management rights are protected. Permission changes apply to everyone with the role.</p>
<form method="post" class="grid" action="/access/{{ $type }}">@csrf
@foreach($fields as $field=>$options)
<label>{{ ucfirst($field) }}<select name="{{ $field }}_id" required><option value="">Choose...</option>
@if($field==='permission')@foreach($options->groupBy(fn($o)=>str_contains($o->name,' / ')?strstr($o->name,' / ',true):'General') as $group=>$list)<optgroup label="{{ $group }}">@foreach($list as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</optgroup>@endforeach @else @foreach($options as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach @endif</select></label>
@endforeach
<label>Action<select name="operation"><option value="grant">Grant</option><option value="revoke">Revoke</option></select></label>
<button>Apply change</button></form></details>
@endforeach
<details class="card"><summary>Role names, order and archival</summary>
@foreach($roleList as $role)
@continue($role->code==='platform-super-administrator')
<form method="post" action="/access/role" class="grid">@csrf
<input type="hidden" name="id" value="{{ $role->id }}"><label>{{ $role->code }}<input name="name" value="{{ $role->name }}" required></label>
<label>Order<input name="position" type="number" value="{{ $role->position }}"></label><label>Availability<select name="active"><option value="1">Active</option><option value="0" @selected(!$role->active)>Archived</option></select></label><button>Save role</button></form>@endforeach</details>
<section class="card"><h2>Active assignments</h2>
@foreach($grants as $g)<div class="line row"><b>{{ $g->person }}</b>{{ $g->role }} &middot; {{ $g->scope }}</div>@endforeach
@if($grants->previousPageUrl())<a href="{{ $grants->previousPageUrl() }}">Previous</a>@endif
@if($grants->nextPageUrl())<a href="{{ $grants->nextPageUrl() }}">Next</a>@endif
</section><section class="card"><h2>Role permissions</h2>
@foreach($roles as $r)<div class="line row"><b>{{ $r->name }}</b>{{ $permissions->whereIn('id',$rights->get($r->id,collect())->pluck('permission_id'))->pluck('name')->join(', ') }}</div>@endforeach
</section>@endsection