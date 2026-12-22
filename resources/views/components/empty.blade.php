@props(['icon' => 'inbox', 'title' => 'Nothing here yet', 'action' => null, 'href' => null])
<div {{ $attributes->class(['empty']) }}><x-icon :name="$icon" size="lg"/><strong>{{ $title }}</strong>@if(trim($slot))<span>{{ $slot }}</span>@endif @if($action && $href)<x-button :href="$href" variant="secondary" icon="plus">{{ $action }}</x-button>@endif</div>
