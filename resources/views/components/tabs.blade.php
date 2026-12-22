@props(['tabs' => [], 'id' => 'tabs'])
{{-- Client-side tabs: panels are rendered on the server; the script only toggles their visibility. --}}
<div class="tabs" role="tablist" data-tabs="{{ $id }}">@foreach($tabs as $key => $label)<button type="button" role="tab" id="{{ $id }}-tab-{{ $key }}" aria-controls="{{ $id }}-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
{{ $slot }}
