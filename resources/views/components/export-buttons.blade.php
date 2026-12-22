@props(['query' => [], 'path' => null])
@php $base = ($path ?? request()->path()); @endphp
<div class="page-actions" role="group" aria-label="Export">
@foreach(['pdf' => ['file-text', 'PDF'], 'xlsx' => ['file-spreadsheet', 'Excel'], 'csv' => ['download', 'CSV']] as $format => [$icon, $label])
<a class="btn btn-secondary btn-sm" href="/{{ $base }}?{{ http_build_query(array_filter($query, fn ($v) => $v !== null && $v !== '') + ['export' => $format]) }}"><x-icon :name="$icon"/>{{ $label }}</a>
@endforeach
</div>
