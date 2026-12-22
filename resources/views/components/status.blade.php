@props(['active' => true, 'label' => null])
<span {{ $attributes->class(['status', $active ? 'status-active' : 'status-inactive']) }}><x-icon :name="$active ? 'circle-check' : 'circle-x'"/>{{ $label ?? ($active ? 'Active' : 'Inactive') }}</span>
