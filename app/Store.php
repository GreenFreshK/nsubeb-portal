<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 11 store and inventory (R05). Balances are never stored: they are the sum of an append-only ledger,
 * computed under a row lock on the store so concurrent movements cannot overdraw stock. Requisitions need a
 * different approving officer, issues are acknowledged by the receiving unit, and serialised assets are tracked
 * individually. No procurement, pricing or financial records.
 */
class Store
{
    public function __construct(private Education $e) {}

    public static function balance(int $store, int $item): int
    {
        return (int) DB::table('stock_moves')->where(['store_id' => $store, 'item_id' => $item])->sum('quantity');
    }

    /** Records one ledger line. Negative movements are refused if they would take the balance below zero. */
    public function move(int $store, int $item, int $qty, string $kind, ?string $ref = null, ?int $reason = null, ?string $note = null, ?int $asset = null): void
    {
        DB::table('stores')->lockForUpdate()->find($store);
        $balance = self::balance($store, $item);
        $name = DB::table('inventory_items')->where('id', $item)->value('name');
        $this->e->check($qty !== 0, 'Quantity must not be zero.');
        $this->e->check($balance + $qty >= 0, "Not enough $name in stock. Balance is $balance.");
        DB::table('stock_moves')->insert(['store_id' => $store, 'item_id' => $item, 'quantity' => $qty, 'kind' => $kind, 'reference' => $ref, 'reason' => $reason, 'note' => $note, 'asset_id' => $asset, 'officer' => auth()->id(), 'created_at' => now()]);
        $reorder = (int) DB::table('inventory_items')->where('id', $item)->value('reorder_level');
        $unit = (int) DB::table('stores')->where('id', $store)->value('unit_id');
        if ($qty < 0 && $balance + $qty <= $reorder && $balance > $reorder && Ops::policy($unit, 'store_low_stock_alerts')) {
            Library::send('store.low_stock', $unit, "$store-$item-".today()->toDateString());
        }
    }

    private function stores(string $right)
    {
        return DB::table('stores as s')->join('units as u', 'u.id', 's.unit_id')->where('s.active', 1)->whereIn('s.unit_id', $this->e->units($right)->select('units.id'))->select('s.*', 'u.name as unit_name')->orderBy('u.name')->orderBy('s.name')->get()->keyBy('id');
    }

    /** Stores a unit may requisition from: active stores at the unit itself or any ancestor. */
    public static function suppliers(int $unit)
    {
        return DB::table('stores as s')->join('units as u', 'u.id', 's.unit_id')->where('s.active', 1)->whereIn('s.unit_id', Scope::path($unit))->select('s.*', 'u.name as unit_name')->get()->keyBy('id');
    }

    public function index(Request $r)
    {
        $view = $this->stores('store.view');
        $requestUnits = Ops::units('store.request');
        abort_if($view->isEmpty() && $requestUnits->isEmpty() && ! Ops::can('store.manage'), 403);
        $store = $view->get($r->integer('store')) ?? $view->first();
        $items = DB::table('inventory_items as i')->join('catalog as c', 'c.id', 'i.category')->join('catalog as m', 'm.id', 'i.measure')->where('i.active', 1)->orderBy('i.name')->select('i.*', 'c.name as category_name', 'm.name as measure_name')->get();
        $balances = $store ? DB::table('stock_moves')->where('store_id', $store->id)->groupBy('item_id')->selectRaw('item_id, sum(quantity) as qty')->pluck('qty', 'item_id') : collect();
        $moves = $store ? DB::table('stock_moves as m')->join('inventory_items as i', 'i.id', 'm.item_id')->join('users as u', 'u.id', 'm.officer')->where('m.store_id', $store->id)->orderByDesc('m.id')->limit(50)->select('m.*', 'i.name as item_name', 'u.name as officer_name')->get() : collect();
        $requisitions = DB::table('requisitions as q')->join('units as u', 'u.id', 'q.unit_id')->join('stores as s', 's.id', 'q.store_id')
            ->where(fn ($b) => $b->whereIn('q.store_id', $view->keys())->orWhereIn('q.unit_id', $requestUnits->keys()))->orderByDesc('q.id')->limit(50)->select('q.*', 'u.name as unit_name', 's.name as store_name')->get();
        $lines = DB::table('requisition_lines as l')->join('inventory_items as i', 'i.id', 'l.item_id')->whereIn('l.requisition_id', $requisitions->pluck('id'))->select('l.*', 'i.name', 'i.serialised')->get()->groupBy('requisition_id');
        $transfers = DB::table('stock_transfers')->where(fn ($b) => $b->whereIn('from_store', $view->keys())->orWhereIn('to_store', $view->keys()))->orderByDesc('id')->limit(30)->get();
        $assets = $store ? DB::table('assets as a')->join('inventory_items as i', 'i.id', 'a.item_id')->where('a.store_id', $store->id)->where('a.state', 'in_store')->select('a.*', 'i.name')->get() : collect();
        $refs = fn ($type) => DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();
        $manageUnits = Ops::units('store.manage');
        $allStores = DB::table('stores as s')->join('units as u', 'u.id', 's.unit_id')->where('s.active', 1)->select('s.*', 'u.name as unit_name')->get();

        return view('operations.store', compact('view', 'store', 'items', 'balances', 'moves', 'requisitions', 'lines', 'transfers', 'assets', 'requestUnits', 'manageUnits', 'allStores')
            + ['categories' => $refs('inventory_category'), 'measures' => $refs('measure'), 'reasons' => $refs('stock_reason'), 'catalogue' => Ops::root('store.manage')]);
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:store,item,receive,adjust,count,request,decide,issue,acknowledge,transfer,accept'])['action'];

        return DB::transaction(fn () => $this->{'act'.Str::studly($action)}($r));
    }

    private function actStore(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'name' => 'required|string|max:120']);
        Ops::allow('store.manage', $d['unit']);
        $this->e->check(! DB::table('stores')->where(['unit_id' => $d['unit'], 'name' => $d['name']])->exists(), 'A store with this name already exists here.');
        $id = DB::table('stores')->insertGetId(['unit_id' => $d['unit'], 'name' => $d['name'], 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('store.created', ['id' => $id]);

        return back()->with('status', 'Store created.');
    }

    private function actItem(Request $r)
    {
        abort_unless(Ops::root('store.manage'), 403);
        $d = $r->validate(['code' => 'required|regex:/^[A-Z0-9][A-Z0-9-]{1,39}$/D', 'name' => 'required|string|max:160', 'category' => 'required|integer|exists:catalog,id,type,inventory_category,active,1',
            'measure' => 'required|integer|exists:catalog,id,type,measure,active,1', 'serialised' => 'boolean', 'reorder_level' => 'required|integer|min:0|max:1000000', 'active' => 'boolean']);
        $old = DB::table('inventory_items')->where('code', $d['code'])->lockForUpdate()->first();
        if ($old) {
            // Serialised status cannot change once stock exists, so ledger meaning is preserved.
            $this->e->check((bool) ($d['serialised'] ?? false) === (bool) $old->serialised || ! DB::table('stock_moves')->where('item_id', $old->id)->exists(), 'Serial tracking cannot change after stock movements.');
        }
        DB::table('inventory_items')->updateOrInsert(['code' => $d['code']], $d + ['serialised' => false, 'active' => true, 'updated_at' => now()] + ($old ? [] : ['created_at' => now()]));
        Registry::audit('store.item', ['before' => $old, 'after' => $d]);

        return back()->with('status', 'Item saved.');
    }

    private function item(int $id)
    {
        $item = DB::table('inventory_items')->where('active', 1)->find($id);
        $this->e->check((bool) $item, 'Choose an active item.');

        return $item;
    }

    /** Serials from a textarea, one per line or comma separated. */
    private function serials(?string $text, int $qty): array
    {
        $list = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $text)), 'strlen')));
        $this->e->check(count($list) === $qty && collect($list)->every(fn ($s) => strlen($s) <= 80), "Enter exactly $qty distinct serial number(s).");

        return $list;
    }

    private function actReceive(Request $r)
    {
        $d = $r->validate(['store' => 'required|integer', 'item' => 'required|integer', 'quantity' => 'required|integer|min:1|max:1000000', 'note' => 'nullable|string|max:240', 'serials' => 'nullable|string|max:20000']);
        $store = DB::table('stores')->find($d['store']);
        abort_unless($store, 404);
        Ops::allow('store.manage', $store->unit_id);
        $item = $this->item($d['item']);
        $ref = 'RCV-'.now()->format('YmdHis');
        if ($item->serialised) {
            foreach ($this->serials($d['serials'] ?? '', $d['quantity']) as $serial) {
                $this->e->check(! DB::table('assets')->where(['item_id' => $item->id, 'serial' => $serial])->exists(), "Serial $serial is already registered.");
                $asset = DB::table('assets')->insertGetId(['item_id' => $item->id, 'serial' => $serial, 'store_id' => $store->id, 'state' => 'in_store', 'created_at' => now(), 'updated_at' => now()]);
                $this->move($store->id, $item->id, 1, 'receipt', $ref, null, $d['note'] ?? null, $asset);
            }
        } else {
            $this->move($store->id, $item->id, $d['quantity'], 'receipt', $ref, null, $d['note'] ?? null);
        }

        return back()->with('status', 'Receipt recorded.');
    }

    private function actAdjust(Request $r)
    {
        $d = $r->validate(['store' => 'required|integer', 'item' => 'required|integer', 'quantity' => 'required|integer|min:-1000000|max:1000000', 'reason' => 'required|string', 'note' => 'required|string|max:240', 'asset' => 'nullable|integer']);
        $store = DB::table('stores')->find($d['store']);
        abort_unless($store, 404);
        Ops::allow('store.manage', $store->unit_id);
        $item = $this->item($d['item']);
        $reason = $this->e->ref('stock_reason', $d['reason']);
        $kind = match ($reason->code) {
            'stock_reason-damage' => 'damage', 'stock_reason-loss' => 'loss', default => 'adjustment'
        };
        if ($item->serialised) {
            $this->e->check($d['quantity'] === -1 && ($d['asset'] ?? null), 'Serialised items are written off one asset at a time.');
            $asset = DB::table('assets')->where(['id' => $d['asset'], 'item_id' => $item->id, 'store_id' => $store->id, 'state' => 'in_store'])->lockForUpdate()->first();
            $this->e->check((bool) $asset, 'Asset is not in this store.');
            DB::table('assets')->where('id', $asset->id)->update(['state' => $kind === 'loss' ? 'lost' : 'damaged', 'store_id' => null, 'updated_at' => now()]);
        }
        $this->move($store->id, $item->id, $d['quantity'], $kind, null, $reason->id, $d['note'], $d['asset'] ?? null);

        return back()->with('status', 'Stock adjusted with its reason.');
    }

    private function actCount(Request $r)
    {
        $d = $r->validate(['store' => 'required|integer', 'counted' => 'required|array', 'counted.*' => 'nullable|integer|min:0|max:1000000']);
        $store = DB::table('stores')->lockForUpdate()->find($d['store']);
        abort_unless($store, 404);
        Ops::allow('store.manage', $store->unit_id);
        $ref = 'CNT-'.now()->format('YmdHis');
        $changed = 0;
        foreach ($d['counted'] as $item => $counted) {
            if ($counted === null) {
                continue;
            }
            $i = $this->item((int) $item);
            $this->e->check(! $i->serialised, 'Count serialised items by asset, then write off missing assets individually.');
            $diff = (int) $counted - self::balance($store->id, $i->id);
            if ($diff !== 0) {
                $this->move($store->id, $i->id, $diff, 'count', $ref, null, 'Stock count');
                $changed++;
            }
        }
        Registry::audit('store.count', ['store' => $store->id, 'reference' => $ref, 'changed' => $changed]);

        return back()->with('status', "Count recorded. $changed balance(s) adjusted.");
    }

    private function actRequest(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'store' => 'required|integer', 'purpose' => 'required|string|max:300', 'quantity' => 'required|array', 'quantity.*' => 'nullable|integer|min:0|max:100000']);
        Ops::allow('store.request', $d['unit']);
        $this->e->check(self::suppliers($d['unit'])->has($d['store']), 'Choose a store at your unit or above it.');
        $lines = array_filter($d['quantity'], fn ($q) => (int) $q > 0);
        $this->e->check(count($lines) > 0 && count($lines) <= 50, 'Request between 1 and 50 items.');
        $id = DB::table('requisitions')->insertGetId(['unit_id' => $d['unit'], 'store_id' => $d['store'], 'state' => 'requested', 'purpose' => $d['purpose'], 'requested_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as $item => $qty) {
            $this->item((int) $item);
            DB::table('requisition_lines')->insert(['requisition_id' => $id, 'item_id' => (int) $item, 'quantity' => (int) $qty]);
        }
        Ops::step('requisition', $id, null, 'requested', $d['purpose']);
        $threshold = Ops::policy((int) DB::table('stores')->where('id', $d['store'])->value('unit_id'), 'store_approval_threshold');
        if ($threshold > 0 && array_sum($lines) <= $threshold) {
            DB::table('requisition_lines')->where('requisition_id', $id)->update(['approved' => DB::raw('quantity')]);
            DB::table('requisitions')->where('id', $id)->update(['state' => 'approved', 'updated_at' => now()]);
            Ops::step('requisition', $id, 'requested', 'approved', "Within the configured threshold of $threshold");
        }

        return back()->with('status', 'Requisition submitted.');
    }

    private function requisition(Request $r)
    {
        $q = DB::table('requisitions')->lockForUpdate()->find($r->integer('requisition'));
        abort_unless($q, 404);

        return [$q, DB::table('stores')->find($q->store_id)];
    }

    private function actDecide(Request $r)
    {
        \App\Impersonation::guard('requisition.decide');
        [$q, $store] = $this->requisition($r);
        $d = $r->validate(['decision' => 'required|in:approved,rejected', 'approved' => 'array', 'approved.*' => 'nullable|integer|min:0', 'comment' => 'nullable|string|max:300|required_if:decision,rejected']);
        Ops::allow('store.approve', $store->unit_id);
        abort_if($q->requested_by === auth()->id(), 403, 'A different officer must decide the requisition.');
        abort_unless(Ops::holdsRole(Ops::workflow('requisition')?->approval_role, $store->unit_id), 403);
        $this->e->check($q->state === 'requested', 'This requisition has already been decided.');
        if ($d['decision'] === 'approved') {
            foreach (DB::table('requisition_lines')->where('requisition_id', $q->id)->get() as $l) {
                $qty = (int) ($d['approved'][$l->id] ?? $l->quantity);
                $this->e->check($qty <= $l->quantity, 'Approved quantities cannot exceed the request.');
                DB::table('requisition_lines')->where('id', $l->id)->update(['approved' => $qty]);
            }
        }
        DB::table('requisitions')->where('id', $q->id)->update(['state' => $d['decision'], 'approved_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('requisition', $q->id, 'requested', $d['decision'], $d['comment'] ?? null);
        Library::send('requisition.decided', $q->unit_id, $q->id);

        return back()->with('status', 'Requisition '.$d['decision'].'.');
    }

    private function actIssue(Request $r)
    {
        [$q, $store] = $this->requisition($r);
        $d = $r->validate(['serials' => 'array', 'serials.*' => 'nullable|string|max:20000']);
        Ops::allow('store.issue', $store->unit_id);
        $this->e->check($q->state === 'approved', 'Only approved requisitions can be issued.');
        foreach (DB::table('requisition_lines')->where('requisition_id', $q->id)->get() as $l) {
            if (! $l->approved) {
                continue;
            }
            $item = DB::table('inventory_items')->find($l->item_id);
            $issued = [];
            if ($item->serialised) {
                foreach ($this->serials($d['serials'][$l->id] ?? '', $l->approved) as $serial) {
                    $asset = DB::table('assets')->where(['item_id' => $item->id, 'serial' => $serial, 'store_id' => $store->id, 'state' => 'in_store'])->lockForUpdate()->first();
                    $this->e->check((bool) $asset, "Serial $serial is not available in this store.");
                    DB::table('assets')->where('id', $asset->id)->update(['state' => 'issued', 'store_id' => null, 'unit_id' => $q->unit_id, 'updated_at' => now()]);
                    $this->move($store->id, $item->id, -1, 'issue', 'REQ-'.$q->id, null, null, $asset->id);
                    $issued[] = $serial;
                }
            } else {
                $this->move($store->id, $item->id, -$l->approved, 'issue', 'REQ-'.$q->id);
            }
            DB::table('requisition_lines')->where('id', $l->id)->update(['issued' => $l->approved, 'serials' => $issued ? json_encode($issued) : null]);
        }
        DB::table('requisitions')->where('id', $q->id)->update(['state' => 'issued', 'issued_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('requisition', $q->id, 'approved', 'issued');

        return back()->with('status', 'Items issued. The receiving unit must acknowledge them.');
    }

    private function actAcknowledge(Request $r)
    {
        \App\Impersonation::guard('requisition.acknowledge');
        [$q] = $this->requisition($r);
        Ops::allow('store.request', $q->unit_id);
        abort_if($q->issued_by === auth()->id(), 403, 'The issuing officer cannot acknowledge receipt.');
        $this->e->check($q->state === 'issued', 'Only issued requisitions can be acknowledged.');
        DB::table('requisitions')->where('id', $q->id)->update(['state' => 'received', 'received_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('requisition', $q->id, 'issued', 'received', $r->input('comment'));

        return back()->with('status', 'Receipt acknowledged.');
    }

    private function actTransfer(Request $r)
    {
        $d = $r->validate(['store' => 'required|integer', 'to' => 'required|integer|different:store', 'quantity' => 'required|array', 'quantity.*' => 'nullable|integer|min:0|max:1000000']);
        $from = DB::table('stores')->find($d['store']);
        $to = DB::table('stores')->where('active', 1)->find($d['to']);
        abort_unless($from && $to, 404);
        Ops::allow('store.issue', $from->unit_id);
        $lines = [];
        foreach (array_filter($d['quantity'], fn ($v) => (int) $v > 0) as $item => $qty) {
            $i = $this->item((int) $item);
            $this->e->check(! $i->serialised, 'Transfer serialised assets through a requisition so each serial is recorded.');
            $lines[] = ['item' => $i->id, 'quantity' => (int) $qty];
        }
        $this->e->check(count($lines) > 0, 'Enter at least one quantity.');
        $id = DB::table('stock_transfers')->insertGetId(['from_store' => $from->id, 'to_store' => $to->id, 'state' => 'sent', 'lines' => json_encode($lines), 'sent_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as $l) {
            $this->move($from->id, $l['item'], -$l['quantity'], 'transfer_out', 'TRF-'.$id);
        }
        Ops::step('transfer', $id, null, 'sent');

        return back()->with('status', 'Transfer sent. The receiving store must accept it.');
    }

    private function actAccept(Request $r)
    {
        \App\Impersonation::guard('transfer.accept');
        $t = DB::table('stock_transfers')->lockForUpdate()->find($r->integer('transfer'));
        abort_unless($t && $t->state === 'sent', 404);
        $to = DB::table('stores')->find($t->to_store);
        Ops::allow('store.manage', $to->unit_id);
        abort_if($t->sent_by === auth()->id(), 403);
        foreach (json_decode($t->lines, true) as $l) {
            $this->move($to->id, $l['item'], $l['quantity'], 'transfer_in', 'TRF-'.$t->id);
        }
        DB::table('stock_transfers')->where('id', $t->id)->update(['state' => 'received', 'received_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('transfer', $t->id, 'sent', 'received');

        return back()->with('status', 'Transfer received.');
    }

    public function report(Request $r)
    {
        $view = $this->stores('store.view');
        abort_if($view->isEmpty(), 403);
        $d = $r->validate(['store' => 'nullable|integer', 'report' => 'required|in:balances,ledger,requisitions', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'export' => 'required|in:xlsx,pdf']);
        $ids = ($d['store'] ?? null) ? [$d['store']] : $view->keys()->all();
        abort_unless(collect($ids)->every(fn ($id) => $view->has($id)), 403);
        $from = $d['from'] ?? today()->subMonth()->toDateString();
        $to = $d['to'] ?? today()->toDateString();
        if ($d['report'] === 'balances') {
            $rows = DB::table('stock_moves as m')->join('inventory_items as i', 'i.id', 'm.item_id')->join('stores as s', 's.id', 'm.store_id')->whereIn('m.store_id', $ids)
                ->groupBy('s.name', 'i.code', 'i.name', 'i.reorder_level')->selectRaw("s.name as store, i.code, i.name, sum(m.quantity) as balance, i.reorder_level, if(sum(m.quantity) <= i.reorder_level, 'Low', 'OK') as status")->orderBy('s.name')->orderBy('i.name')->get()->map(fn ($x) => array_values((array) $x));
            $headers = ['Store', 'Code', 'Item', 'Balance', 'Reorder level', 'Status'];
        } elseif ($d['report'] === 'ledger') {
            $rows = DB::table('stock_moves as m')->join('inventory_items as i', 'i.id', 'm.item_id')->join('stores as s', 's.id', 'm.store_id')->join('users as u', 'u.id', 'm.officer')->leftJoin('catalog as c', 'c.id', 'm.reason')
                ->whereIn('m.store_id', $ids)->whereBetween(DB::raw('date(m.created_at)'), [$from, $to])->orderBy('m.id')->limit(20000)
                ->get(['m.created_at', 's.name as store', 'i.name', 'm.kind', 'm.quantity', 'm.reference', 'c.name as reason', 'm.note', 'u.name as officer'])->map(fn ($x) => array_values((array) $x));
            $headers = ['Time', 'Store', 'Item', 'Movement', 'Quantity', 'Reference', 'Reason', 'Note', 'Officer'];
        } else {
            $rows = DB::table('requisitions as q')->join('units as u', 'u.id', 'q.unit_id')->join('requisition_lines as l', 'l.requisition_id', 'q.id')->join('inventory_items as i', 'i.id', 'l.item_id')
                ->whereIn('q.store_id', $ids)->whereBetween(DB::raw('date(q.created_at)'), [$from, $to])->orderBy('q.id')
                ->get(['q.id', 'q.created_at', 'u.name as unit', 'i.name', 'l.quantity', 'l.approved', 'l.issued', 'q.state'])->map(fn ($x) => array_values((array) $x));
            $headers = ['Requisition', 'Date', 'Requesting unit', 'Item', 'Requested', 'Approved', 'Issued', 'Status'];
        }

        return Ops::export($d['export'], 'Store '.$d['report'], $headers, $rows, 'store-'.$d['report'], ['Period' => "$from to $to", 'Stores' => $view->only($ids)->pluck('name')->implode(', ')]);
    }
}
