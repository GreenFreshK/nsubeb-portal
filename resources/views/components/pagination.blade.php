@props(['rows'])
@if($rows->previousPageUrl() || $rows->nextPageUrl())
<nav class="pagination" aria-label="Pagination">
@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" rel="prev"><x-icon name="arrow-left"/> Previous</a>@else<span class="disabled">Previous</span>@endif
<span>Page {{ $rows->currentPage() }}</span>
@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}" rel="next">Next <x-icon name="arrow-right"/></a>@else<span class="disabled">Next</span>@endif
</nav>@endif
