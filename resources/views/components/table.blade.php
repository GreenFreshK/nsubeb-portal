@props(['headers' => [], 'empty' => 'No records to show.', 'rows' => null])
<div {{ $attributes->class(['table-wrap']) }}>
<table><thead><tr>@foreach($headers as $h)<th scope="col">{{ $h }}</th>@endforeach</tr></thead>
<tbody>@if(trim($slot)){{ $slot }}@else<tr><td colspan="{{ max(1, count($headers)) }}"><x-empty icon="inbox" :title="$empty"/></td></tr>@endif</tbody></table>
</div>
