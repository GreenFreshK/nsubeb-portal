@props(['lines' => 3])
<div aria-hidden="true"><span class="skeleton lg"></span>@for($i = 0; $i < $lines; $i++)<span class="skeleton"></span>@endfor</div>
