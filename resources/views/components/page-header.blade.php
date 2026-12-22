@props(['title', 'subtitle' => null, 'crumbs' => []])
<div class="page-header">
<div>@if($crumbs)<x-breadcrumb :items="$crumbs"/>@endif<h1>{{ $title }}</h1>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div>
@if(trim($slot))<div class="page-actions">{{ $slot }}</div>@endif
</div>
