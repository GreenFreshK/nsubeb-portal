@props(['id', 'title'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes }}>
<div class="modal-head"><h2 id="{{ $id }}-title">{{ $title }}</h2><button type="button" class="icon-btn" data-close aria-label="Close"><x-icon name="x"/></button></div>
<div class="modal-body">{{ $slot }}</div>
@isset($footer)<div class="modal-foot">{{ $footer }}</div>@endisset
</dialog>
