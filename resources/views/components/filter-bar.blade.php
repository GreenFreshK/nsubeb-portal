@props(['action' => null, 'method' => 'get'])
<form {{ $attributes->class(['filter-bar']) }} method="{{ $method }}" @if($action) action="{{ $action }}" @endif>
{{ $slot }}
<div class="actions"><x-button type="submit" variant="primary" icon="filter">Apply</x-button>@isset($reset)<a class="btn btn-secondary" href="{{ $reset }}">Reset</a>@endisset</div>
</form>
