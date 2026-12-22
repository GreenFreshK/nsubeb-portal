@props(['type' => 'success'])
<div {{ $attributes->class(['toast', 'toast-'.$type]) }} role="status" data-toast><x-icon :name="$type === 'danger' ? 'circle-x' : 'circle-check'"/><div>{{ $slot }}</div><button type="button" data-dismiss aria-label="Dismiss"><x-icon name="x"/></button></div>
