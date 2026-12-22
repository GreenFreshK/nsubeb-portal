{{-- Impersonation buttons. Shown only when App\Impersonation says the signed-in user is eligible; start re-checks everything on the server. --}}
@php $modes = App\Impersonation::modesFor($target); @endphp
@if($modes)
<form method="post" action="/impersonation" class="inline">@csrf<input type="hidden" name="target" value="{{ $target->id }}">
<span>{{ $target->name }}</span>
@if(in_array('view',$modes))<button name="mode" value="view">View as</button>@endif
@if(in_array('act',$modes))<button class="quiet" name="mode" value="act">Act as</button>@endif</form>
@endif
