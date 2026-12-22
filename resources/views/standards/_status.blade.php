{{-- Lifecycle buttons for a session or term. $bare: buttons only, no wrapping row. --}}
@php $st = App\AcademicCalendar::status($row); $kind = $row->type === 'session' ? 'session' : 'term'; @endphp
@unless($bare ?? false)<div class="page-actions">@endunless
@if($st !== 'closed' && ! $row->eligible)<form method="post" class="inline">@csrf<input type="hidden" name="action" value="current"><input type="hidden" name="id" value="{{ $row->id }}"><x-button size="sm" variant="secondary">Make current</x-button></form>@endif
@if($st === 'planned')<form method="post" class="inline">@csrf<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="to" value="open"><x-button size="sm" variant="secondary">Open</x-button></form>@endif
@if($st === 'open')<x-button size="sm" variant="secondary" :href="'?'.http_build_query(array_filter(['page' => request()->query('page'), 'check' => $row->id])).'#checklist'">Checklist</x-button>
<x-modal-button label="Close" variant="danger" title="Close {{ $kind }}"><form method="post">@csrf<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="to" value="closed">
<p class="muted">Review the pre-close checklist first.</p><label>Reason<input name="reason" required minlength="5" maxlength="240"></label><label class="checks"><span><input type="checkbox" name="confirm" value="1" required> I reviewed the pre-close checklist</span></label>
@if($kind === 'session')<p class="muted">All terms of this session close too.</p>@endif<button class="danger">Close {{ $kind }}</button></form></x-modal-button>@endif
@if($st === 'closed' && $reopen)<x-modal-button label="Reopen" title="Reopen {{ $kind }}"><form method="post">@csrf<input type="hidden" name="action" value="status"><input type="hidden" name="id" value="{{ $row->id }}"><input type="hidden" name="to" value="open">
<label>Reason<input name="reason" required minlength="5" maxlength="240"></label><button>Reopen {{ $kind }}</button></form></x-modal-button>@endif
@if($st === 'closed' && ! $reopen)<span class="muted">Closed. Reopening needs calendar.reopen.</span>@endif
@unless($bare ?? false)</div>@endunless
