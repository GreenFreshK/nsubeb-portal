@extends('layout')
@section('title', 'LGEA offices')
@section('body')
<x-card>
  <div class="card-header"><div><h2><span class="card-title-icon"><x-icon name="building-2"/></span>LGEA offices</h2><span class="sub">Local Government Education Authorities in your jurisdiction</span></div>
    @if($canExport)<x-export-buttons :query="$query"/>@endif</div>
  <form method="get" class="filter-row" role="search">
    <label>Search<span class="input-group"><input name="q" value="{{ $query['q'] ?? '' }}" placeholder="Search LGEA offices by name or code" maxlength="120"><button aria-label="Search"><x-icon name="search"/></button></span></label>
  </form>
  @if($rows->total() === 0)
  <x-empty icon="building-2" title="No LGEA offices match">Clear the search to see every LGEA office in your jurisdiction.</x-empty>
  @else
  <div class="table-wrap plain"><table>
  <thead><tr><th>#</th><th>LGEA office</th><th>Schools</th><th>Learners</th><th>Staff</th><th>Status</th><th class="right">Actions</th></tr></thead>
  <tbody>
  @foreach($rows as $l)
  @php $n = ($rows->currentPage() - 1) * $rows->perPage() + $loop->iteration; $cands = $entries[$l['_unit']] ?? collect(); $dialog = 'enter-'.$l['_unit']; @endphp
  <tr>
  <td class="num">#{{ str_pad($n, 2, '0', STR_PAD_LEFT) }}</td>
  <td><div class="entity"><span class="entity-logo" aria-hidden="true">{{ $l['_initials'] }}</span><div><strong>{{ $l['name'] }}</strong><small><span><x-icon name="hash"/>{{ $l['code'] }}</span></small></div></div></td>
  <td><a href="/schools?lgea={{ $l['_unit'] }}" class="count-pill"><x-icon name="school"/>{{ number_format($l['schools']) }}</a></td>
  <td>{{ number_format($l['learners']) }}</td>
  <td>{{ number_format($l['staff']) }}</td>
  <td><x-status :active="$l['_active']" :label="$l['status']"/></td>
  <td><div class="actions">
    @if($canEnter && ($root || $cands->isNotEmpty()))<button type="button" class="act act-blue" data-open="{{ $dialog }}" aria-label="Enter {{ $l['name'] }}" title="Enter LGEA office"><x-icon name="eye"/></button>@endif
    <a class="act act-lilac" href="/units/{{ $l['_unit'] }}" aria-label="Details of {{ $l['name'] }}" title="Office details"><x-icon name="info"/></a>
    <a class="act act-purple" href="/schools?lgea={{ $l['_unit'] }}" aria-label="Schools in {{ $l['name'] }}" title="Schools"><x-icon name="school"/></a>
  </div>
  @if($canEnter && ($root || $cands->isNotEmpty()))<x-enter-modal :id="$dialog" :title="'Enter '.$l['name']" :candidates="$cands" :default-mode="$defaultMode" :root="$root" :return-to="request()->getRequestUri()"/>@endif
  </td></tr>
  @endforeach
  </tbody>
  <tfoot><tr><td></td><td>Total</td><td>{{ number_format($result->totals['schools']) }}</td><td>{{ number_format($result->totals['learners']) }}</td><td>{{ number_format($result->totals['staff']) }}</td><td></td><td></td></tr></tfoot>
  </table></div>
  <div class="table-foot"><span>Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ number_format($rows->total()) }} &middot; Generated {{ $result->stamp() }} &middot; <span class="fingerprint">Fingerprint {{ $result->fingerprint }}</span></span><x-pagination :rows="$rows"/></div>
  @endif
</x-card>
@endsection
