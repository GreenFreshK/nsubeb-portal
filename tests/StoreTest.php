<?php

namespace Tests;

use App\Store;
use Illuminate\Support\Facades\DB;

class StoreTest extends OperationsTestCase
{
    public function test_ledger_requisition_issue_acknowledge_transfer_count_and_reports()
    {
        $area = $this->id('DEV-A');
        $a = $this->id('DEV-A1');
        $this->as('platform');
        $furniture = $this->id('inventory_category-stationery', 'catalog');
        $piece = $this->id('measure-piece', 'catalog');
        $this->post('/store', ['action' => 'item', 'code' => 'QA-CHALK', 'name' => 'QA chalk', 'category' => $furniture, 'measure' => $piece, 'reorder_level' => 5, 'serialised' => 0, 'active' => 1])->assertSessionHasNoErrors();
        $this->post('/store', ['action' => 'item', 'code' => 'QA-TAB', 'name' => 'QA tablet', 'category' => $this->id('inventory_category-ict-equipment', 'catalog'), 'measure' => $piece, 'reorder_level' => 0, 'serialised' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $chalk = $this->id('QA-CHALK', 'inventory_items');
        $tab = $this->id('QA-TAB', 'inventory_items');
        foreach ([[$area, 'QA area store'], [$this->id('HQ'), 'QA central store'], [$this->id('DEV-B'), 'QA B store']] as [$unit, $name]) {
            $this->post('/store', ['action' => 'store', 'unit' => $unit, 'name' => $name])->assertSessionHasNoErrors();
        }
        $lgea = DB::table('stores')->where('name', 'QA area store')->value('id');
        $central = DB::table('stores')->where('name', 'QA central store')->value('id');
        $bstore = DB::table('stores')->where('name', 'QA B store')->value('id');
        // A school officer cannot change the catalogue.
        $this->as('school');
        $this->post('/store', ['action' => 'item', 'code' => 'QA-X', 'name' => 'X', 'category' => $furniture, 'measure' => $piece, 'reorder_level' => 0])->assertForbidden();

        $this->as('hq');
        $this->post('/store', ['action' => 'receive', 'store' => $lgea, 'item' => $chalk, 'quantity' => 20])->assertSessionHasNoErrors();
        $this->post('/store', ['action' => 'receive', 'store' => $lgea, 'item' => $tab, 'quantity' => 2, 'serials' => "T1\nT2"])->assertSessionHasNoErrors();
        $this->post('/store', ['action' => 'receive', 'store' => $lgea, 'item' => $tab, 'quantity' => 1, 'serials' => 'T1'])->assertSessionHasErrors();
        $this->post('/store', ['action' => 'receive', 'store' => $lgea, 'item' => $tab, 'quantity' => 2, 'serials' => 'T3'])->assertSessionHasErrors();
        $this->assertSame([20, 2], [Store::balance($lgea, $chalk), Store::balance($lgea, $tab)]);

        // Requisition from the school to its LGEA store. A store in another authority is refused.
        $this->as('school');
        $this->post('/store', ['action' => 'request', 'unit' => $a, 'store' => $bstore, 'purpose' => 'QA', 'quantity' => [$chalk => 1]])->assertSessionHasErrors();
        $this->post('/store', ['action' => 'request', 'unit' => $a, 'store' => $lgea, 'purpose' => 'Term supplies', 'quantity' => [$chalk => 18, $tab => 1]])->assertSessionHasNoErrors();
        $req = DB::table('requisitions')->where(['unit_id' => $a, 'store_id' => $lgea])->first();
        $this->post('/store', ['action' => 'decide', 'requisition' => $req->id, 'decision' => 'approved'])->assertForbidden();
        $lines = DB::table('requisition_lines')->where('requisition_id', $req->id)->pluck('id', 'item_id');
        $this->as('area');
        $this->post('/store', ['action' => 'decide', 'requisition' => $req->id, 'decision' => 'approved', 'approved' => [$lines[$chalk] => 19, $lines[$tab] => 1]])->assertSessionHasErrors();
        $this->post('/store', ['action' => 'decide', 'requisition' => $req->id, 'decision' => 'approved', 'approved' => [$lines[$chalk] => 16, $lines[$tab] => 1]])->assertSessionHasNoErrors();
        $this->as('hq');
        $this->post('/store', ['action' => 'issue', 'requisition' => $req->id, 'serials' => [$lines[$tab] => 'T9']])->assertSessionHasErrors();
        $this->assertSame(20, Store::balance($lgea, $chalk));
        $this->post('/store', ['action' => 'issue', 'requisition' => $req->id, 'serials' => [$lines[$tab] => 'T1']])->assertSessionHasNoErrors();
        $this->assertSame([4, 1], [Store::balance($lgea, $chalk), Store::balance($lgea, $tab)]);
        $this->assertSame(['issued', $a], [DB::table('assets')->where('serial', 'T1')->value('state'), DB::table('assets')->where('serial', 'T1')->value('unit_id')]);
        $this->post('/store', ['action' => 'acknowledge', 'requisition' => $req->id])->assertForbidden();
        $this->as('school');
        $this->post('/store', ['action' => 'acknowledge', 'requisition' => $req->id])->assertSessionHasNoErrors();
        $this->assertSame('received', DB::table('requisitions')->find($req->id)->state);
        $this->assertSame(['requested', 'approved', 'issued', 'received'], \App\Ops::steps('requisition', $req->id)->pluck('to_stage')->all());

        // Overdraw is refused and leaves the requisition approved.
        $this->post('/store', ['action' => 'request', 'unit' => $a, 'store' => $lgea, 'purpose' => 'More', 'quantity' => [$chalk => 10]])->assertSessionHasNoErrors();
        $second = DB::table('requisitions')->where(['unit_id' => $a, 'purpose' => 'More'])->first();
        $this->as('area');
        $this->post('/store', ['action' => 'decide', 'requisition' => $second->id, 'decision' => 'approved'])->assertSessionHasNoErrors();
        $this->as('hq');
        $this->post('/store', ['action' => 'issue', 'requisition' => $second->id])->assertSessionHasErrors();
        $this->assertSame('approved', DB::table('requisitions')->find($second->id)->state);
        $this->assertSame(4, Store::balance($lgea, $chalk));

        // Damage, loss of a serialised asset, count and transfer.
        $this->post('/store', ['action' => 'adjust', 'store' => $lgea, 'item' => $chalk, 'quantity' => -1, 'reason' => 'stock_reason-damage', 'note' => 'Broken box'])->assertSessionHasNoErrors();
        $t2 = DB::table('assets')->where('serial', 'T2')->value('id');
        $this->post('/store', ['action' => 'adjust', 'store' => $lgea, 'item' => $tab, 'quantity' => -1, 'reason' => 'stock_reason-loss', 'note' => 'Missing', 'asset' => $t2])->assertSessionHasNoErrors();
        $this->assertSame('lost', DB::table('assets')->find($t2)->state);
        $this->post('/store', ['action' => 'count', 'store' => $lgea, 'counted' => [$chalk => 2]])->assertSessionHasNoErrors();
        $this->assertSame(2, Store::balance($lgea, $chalk));
        $this->post('/store', ['action' => 'transfer', 'store' => $lgea, 'to' => $central, 'quantity' => [$chalk => 1]])->assertSessionHasNoErrors();
        $transfer = DB::table('stock_transfers')->where('from_store', $lgea)->first();
        $this->post('/store', ['action' => 'accept', 'transfer' => $transfer->id])->assertForbidden();
        $this->as('platform');
        $this->post('/store', ['action' => 'accept', 'transfer' => $transfer->id])->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 0], [Store::balance($lgea, $chalk), Store::balance($central, $chalk), Store::balance($lgea, $tab)]);
        $this->assertSame(['receipt', 'issue', 'damage', 'count', 'transfer_out'], DB::table('stock_moves')->where(['store_id' => $lgea, 'item_id' => $chalk])->orderBy('id')->pluck('kind')->all());

        // Reports reconcile with the ledger, and another authority cannot read them.
        $this->as('area');
        $this->get('/store?store='.$lgea)->assertOk()->assertSee('QA chalk');
        $path = storage_path('app/private/qa-store.xlsx');
        file_put_contents($path, $this->get("/store/report?store=$lgea&report=balances&export=xlsx")->assertOk()->baseResponse->getFile()->getContent());
        $row = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray())->first(fn ($r) => ($r[1] ?? '') === 'QA-CHALK');
        $this->assertEquals(1, $row[3]);
        $this->assertSame('Low', $row[5]);
        $pdf = $this->get("/store/report?store=$lgea&report=ledger&export=pdf")->assertOk()->getContent();
        $this->assertStringContainsString('transfer_out', $this->pdfText($pdf, 'qa-ledger'));
        $this->as('other');
        $this->get("/store/report?store=$lgea&report=balances&export=xlsx")->assertForbidden();
    }

    public function test_approval_threshold_policy()
    {
        $area = $this->id('DEV-A');
        $a = $this->id('DEV-A1');
        $this->as('platform');
        $this->post('/store', ['action' => 'store', 'unit' => $area, 'name' => 'QA threshold store']);
        $store = DB::table('stores')->where('name', 'QA threshold store')->value('id');
        $item = DB::table('inventory_items')->insertGetId(['code' => 'QA-PEN', 'name' => 'QA pen', 'category' => $this->id('inventory_category-stationery', 'catalog'), 'measure' => $this->id('measure-piece', 'catalog'), 'reorder_level' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/operations/settings', ['unit' => $area, 'policy' => 'store_approval_threshold', 'amount' => 5, 'effective' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->as('school');
        $this->post('/store', ['action' => 'request', 'unit' => $a, 'store' => $store, 'purpose' => 'Small', 'quantity' => [$item => 3]])->assertSessionHasNoErrors();
        $this->post('/store', ['action' => 'request', 'unit' => $a, 'store' => $store, 'purpose' => 'Large', 'quantity' => [$item => 6]])->assertSessionHasNoErrors();
        $this->assertSame('approved', DB::table('requisitions')->where('purpose', 'Small')->value('state'));
        $this->assertSame('requested', DB::table('requisitions')->where('purpose', 'Large')->value('state'));
    }
}
