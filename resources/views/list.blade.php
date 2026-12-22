@foreach($items as $item)
<a class="line row" href="/units/{{ $item->id }}"><span>{{ $item->name }}</span><small>{{ $item->kind }} &nbsp; / &nbsp; {{ $item->code }} &rsaquo;</small></a>
@endforeach
<div class="row">@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</div>