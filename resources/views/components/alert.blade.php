@props(['type' => 'info'])
@php $icons = ['info' => 'info', 'success' => 'circle-check', 'warning' => 'triangle-alert', 'danger' => 'circle-x']; @endphp
<div {{ $attributes->class(['alert', 'alert-'.$type]) }} role="{{ $type === 'danger' ? 'alert' : 'status' }}"><x-icon :name="$icons[$type] ?? 'info'"/><div>{{ $slot }}</div></div>
