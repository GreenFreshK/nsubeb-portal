{{-- A button that opens its form in a modal. Usage: <x-modal-button label="Edit" title="Edit ECCDE">form</x-modal-button>. Variant defaults to secondary. --}}
@props(['label', 'title' => null, 'variant' => 'secondary', 'size' => 'sm', 'wide' => true])
@php $mid = 'modal-'.\Illuminate\Support\Str::random(10); @endphp
<x-button type="button" :size="$size" :variant="$variant" data-open="{{ $mid }}">{{ $label }}</x-button>
<x-modal :id="$mid" :title="$title ?? $label" @class(['modal-wide' => $wide])>{{ $slot }}</x-modal>
