@if($rows->total() === 0)
<x-empty icon="school" title="No schools match these filters">Clear the filters or search for another name or code.</x-empty>
@else
<div class="table-wrap plain"><table>
<thead><tr><th>#</th><th>School</th><th>Learners</th><th>Staff</th><th>Status</th><th class="right">Actions</th></tr></thead>
<tbody>
@foreach($rows as $i => $s)
@php $n = ($rows->currentPage() - 1) * $rows->perPage() + $loop->iteration; $cands = $entries[$s['_unit']] ?? collect(); $dialog = 'enter-'.$s['_unit']; @endphp
<tr>
<td class="num">#{{ str_pad($n, 2, '0', STR_PAD_LEFT) }}</td>
<td><div class="entity"><span class="entity-logo" aria-hidden="true">{{ $s['_initials'] }}</span><div><strong>{{ $s['name'] }}</strong>
  <small><span><x-icon name="hash"/>{{ $s['code'] }}</span>@if($s['location'])<span><x-icon name="map-pin"/>{{ strtoupper($s['location']) }}</span>@endif<span>{{ $s['type'] }} &middot; {{ $s['ownership'] }}</span></small></div></div></td>
<td><span class="count-pill"><x-icon name="users"/>{{ number_format($s['learners']) }}</span></td>
<td>{{ number_format($s['staff']) }}</td>
<td><x-status :active="$s['_active']" :label="$s['status']"/></td>
<td><div class="actions">
  @if($canEnter && ($root || $cands->isNotEmpty()))<button type="button" class="act act-blue" data-open="{{ $dialog }}" aria-label="Enter {{ $s['name'] }}" title="Enter school"><x-icon name="eye"/></button>@endif
  <a class="act act-lilac" href="/registry/school/{{ $s['_unit'] }}" aria-label="Profile of {{ $s['name'] }}" title="School profile"><x-icon name="info"/></a>
  <details class="menu" data-menu><summary class="act act-purple" aria-label="More actions for {{ $s['name'] }}" title="More"><x-icon name="ellipsis-vertical"/></summary>
    <div class="menu-panel"><a href="/registry/school/{{ $s['_unit'] }}#edit"><x-icon name="pencil"/>Edit profile</a><a href="/staff?unit={{ $s['_unit'] }}"><x-icon name="users"/>Staff</a><a href="/learners?unit={{ $s['_unit'] }}"><x-icon name="graduation-cap"/>Learners</a></div></details>
</div>
@if($canEnter && ($root || $cands->isNotEmpty()))<x-enter-modal :id="$dialog" :title="'Enter '.$s['name']" :candidates="$cands" :default-mode="$defaultMode" :root="$root" :return-to="request()->getRequestUri()"/>@endif
</td></tr>
@endforeach
</tbody>
@if($result->totals)<tfoot><tr><td></td><td>Total ({{ number_format($rows->total()) }} schools)</td><td>{{ number_format($result->totals['learners']) }}</td><td>{{ number_format($result->totals['staff']) }}</td><td></td><td></td></tr></tfoot>@endif
</table></div>
<div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }} &middot; Generated {{ $result->stamp() }} &middot; <span class="fingerprint">Fingerprint {{ $result->fingerprint }}</span></span><x-pagination :rows="$rows"/></div>
@endif
