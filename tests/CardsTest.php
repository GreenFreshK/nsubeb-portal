<?php

namespace Tests;

use App\Qr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CardsTest extends OperationsTestCase
{
    public function test_qr_encoder_matches_reference_values_and_round_trips()
    {
        // Reed-Solomon reference: "HELLO WORLD" 1-M data codewords and published error correction codewords.
        $this->assertSame([196, 35, 39, 119, 235, 215, 231, 226, 93, 23], Qr::ecc([32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17], 10));
        foreach (['101010000010010', '101000100100101', '101111001111100', '101101101001011', '100010111111001', '100000011001110', '100111110010111', '100101010100000'] as $mask => $bits) {
            $this->assertSame($bits, str_pad(decbin(Qr::formatBits($mask)), 15, '0', STR_PAD_LEFT));
        }
        $this->assertSame(0x07C94, Qr::versionBits(7));
        foreach (['x', 'http://127.0.0.1:8013/verify/'.str_repeat('a1', 16), str_repeat('Z', 200)] as $text) {
            $m = Qr::matrix($text);
            $v = (count($m) - 17) / 4;
            $format = 0;
            foreach ([[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8], [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]] as $i => [$x, $y]) {
                $format |= ($m[$y][$x] ? 1 : 0) << $i;
            }
            $mask = array_search($format, array_map([Qr::class, 'formatBits'], range(0, 7)), true);
            $this->assertIsInt($mask);
            $bytes = [];
            foreach (Qr::cells(Qr::functionMap($v)) as $i => [$x, $y]) {
                $bytes[$i >> 3] = (($bytes[$i >> 3] ?? 0) << 1) | (($m[$y][$x] !== Qr::maskBit($mask, $x, $y)) ? 1 : 0);
            }
            $expected = Qr::codewords($text, $v);
            $this->assertSame($expected, array_slice($bytes, 0, count($expected)));
        }
        $this->assertStringStartsWith("\x89PNG", Qr::png('test'));
    }

    private function design($unit, $code, $kind = 'staff', array $extra = [])
    {
        $this->post('/cards/designs', array_merge(['unit' => $unit, 'code' => $code, 'title' => "Design $code", 'effective' => today()->toDateString(), 'kind' => $kind, 'prefix' => 'QA-'.strtoupper(substr($kind, 0, 1)),
            'validity_days' => 365, 'fields' => ['name', 'identifier', 'unit', $kind === 'staff' ? 'designation' : 'class'], 'colour' => '#086046', 'accent' => '#ccaa56',
            'heading' => 'Nasarawa SUBEB', 'subheading' => 'QA card', 'photo_document' => 'document-passport'], $extra))->assertRedirect();
        $id = DB::table('definitions')->where(['family' => 'card_design', 'code' => $code, 'unit_id' => $unit])->orderByDesc('version')->value('id');
        $this->post('/cards/designs', ['unit' => $unit, 'id' => $id, 'action' => 'publish'])->assertRedirect();

        return $id;
    }

    public function test_design_issue_verify_replace_and_revoke()
    {
        $hq = $this->id('HQ');
        $a = $this->id('DEV-A1');
        $b = $this->id('DEV-B1');
        $staff = $this->staff($a, 'CardHolder');
        $other = $this->staff($b, 'OtherCard');
        $this->as('platform');
        $this->get('/cards/designs?unit='.$hq)->assertOk();
        // Invalid design input is rejected: arbitrary field and colour markup.
        $this->post('/cards/designs', ['unit' => $hq, 'code' => 'bad', 'title' => 'Bad', 'effective' => today()->toDateString(), 'kind' => 'staff', 'prefix' => 'QA', 'validity_days' => 365,
            'fields' => ['birth'], 'colour' => 'red;x', 'accent' => '#000000', 'heading' => 'x'])->assertSessionHasErrors();
        $design = $this->design($hq, 'qa-staff');
        $this->assertSame('published', DB::table('definitions')->find($design)->state);
        // A second version supersedes the first for new cards only.
        $v2 = $this->design($hq, 'qa-staff', 'staff', ['validity_days' => 400]);
        $this->assertSame('superseded', DB::table('definitions')->find($design)->state);

        // School administrator at A1 issues through the HTTP route.
        $this->as('school');
        $this->get('/cards?unit='.$a)->assertOk()->assertSee('Issue one card');
        $identifier = DB::table('people')->find($staff)->identifier;
        $this->post('/cards', ['action' => 'issue', 'unit' => $a, 'design' => $v2, 'identifier' => $identifier])->assertRedirect()->assertSessionHas('printed');
        $card = DB::table('id_cards')->where(['person_id' => $staff, 'current' => 1])->first();
        $this->assertSame(today()->addDays(400)->toDateString(), $card->valid_until);
        $this->assertStringStartsWith('QA-S-'.date('Y').'-', $card->number);
        $snap = json_decode($card->snapshot, true);
        $this->assertSame('Demo School A1', $snap['unit']);
        $this->assertArrayNotHasKey('birth', $snap);
        // Duplicate active card refused.
        $this->post('/cards', ['action' => 'issue', 'unit' => $a, 'design' => $v2, 'identifier' => $identifier])->assertSessionHasErrors();
        // Cross-school issue denied.
        $this->post('/cards', ['action' => 'issue', 'unit' => $a, 'design' => $v2, 'identifier' => DB::table('people')->find($other)->identifier])->assertForbidden();
        $this->as('other');
        $this->post('/cards', ['action' => 'revoke', 'card' => $card->id, 'reason' => 'card_revocation-lost'])->assertForbidden();
        $this->get('/cards/print?ids='.$card->id)->assertForbidden();

        // PDF output contains the card number.
        $this->as('school');
        $pdf = $this->get('/cards/print?ids='.$card->id)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringContainsString($card->number, $this->pdfText($pdf, 'qa-card'));

        // Public verification is minimal; authenticated officers see detail.
        $handle = Crypt::decryptString($card->handle);
        auth()->logout();
        $this->flushSession();
        $public = $this->get('/verify/'.$handle)->assertOk()->assertSee('Valid card')->assertSee($card->number)->assertSee('T. C.');
        $public->assertDontSee('CardHolder')->assertDontSee($identifier);
        $this->get('/verify/'.str_repeat('0', 32))->assertOk()->assertSee('Card not recognised');
        $this->get('/verify/not-a-handle')->assertNotFound();
        $this->as('school');
        $this->get('/verify/'.$handle)->assertOk()->assertSee('CardHolder')->assertSee($identifier);
        $this->assertSame(2, DB::table('card_checks')->where('card_id', $card->id)->count());
        $this->assertSame('unknown', DB::table('card_checks')->orderByDesc('id')->skip(1)->value('result'));

        // Public initials can be switched off by policy.
        $this->as('platform');
        $this->post('/operations/settings', ['unit' => $hq, 'policy' => 'card_public_initials', 'amount' => 0, 'effective' => today()->toDateString()])->assertRedirect();
        auth()->logout();
        $this->flushSession();
        $this->get('/verify/'.$handle)->assertDontSee('T. C.');

        // Replacement keeps the person ID and invalidates the old handle.
        $this->as('school');
        $this->post('/cards', ['action' => 'replace', 'card' => $card->id, 'reason' => 'card_revocation-damaged'])->assertRedirect();
        $old = DB::table('id_cards')->find($card->id);
        $new = DB::table('id_cards')->where(['person_id' => $staff, 'current' => 1])->first();
        $this->assertSame('replaced', $old->state);
        $this->assertSame($new->id, $old->replaced_by);
        $this->assertSame($staff, $new->person_id);
        $this->get('/verify/'.$handle)->assertSee('Replaced card');
        $this->get('/verify/'.Crypt::decryptString($new->handle))->assertSee('Valid card');
        $this->post('/cards', ['action' => 'revoke', 'card' => $new->id, 'reason' => 'card_revocation-lost'])->assertRedirect();
        $this->get('/verify/'.Crypt::decryptString($new->handle))->assertSee('Revoked card');
        // Expiry is evaluated at verification time.
        DB::table('id_cards')->where('id', $new->id)->update(['state' => 'active', 'current' => null, 'valid_until' => today()->subDay()]);
        $this->get('/verify/'.Crypt::decryptString($new->handle))->assertSee('Expired card');
        $this->assertGreaterThan(0, DB::table('audit_events')->where('action', 'card.revoked')->count());
    }

    public function test_bulk_issue_limit_local_design_and_my_card()
    {
        $a = $this->id('DEV-A1');
        $area = $this->id('DEV-A');
        $ac = $this->academic($a, 'card');
        foreach ([1, 2, 3] as $i) {
            $this->learner($a, 'BulkCard'.$i, 'QABulk'.$i, $ac['class']);
        }
        $this->as('platform');
        $design = $this->design($area, 'qa-learner', 'learner');
        // The LGEA design applies to its school but not to the other authority.
        $this->assertNotNull(\App\Ops::definition('card_design', $a, 'qa-learner'));
        $this->assertNull(\App\Ops::definition('card_design', $this->id('DEV-B1'), 'qa-learner'));
        $this->post('/operations/settings', ['unit' => $a, 'policy' => 'card_batch_limit', 'amount' => 2, 'effective' => today()->toDateString()])->assertRedirect();
        $this->assertSame(2, \App\Ops::policy($a, 'card_batch_limit'));
        $this->as('school');
        $this->post('/operations/settings', ['unit' => $a, 'policy' => 'card_batch_limit', 'amount' => 50, 'effective' => today()->toDateString()])->assertForbidden();
        $this->post('/cards', ['action' => 'bulk', 'unit' => $a, 'design' => $design, 'class_id' => $ac['class']])->assertSessionHasErrors();
        $this->as('platform');
        $this->post('/operations/settings', ['unit' => $a, 'policy' => 'card_batch_limit', 'amount' => 3, 'effective' => today()->toDateString()])->assertRedirect();
        $this->as('school');
        $this->post('/cards', ['action' => 'bulk', 'unit' => $a, 'design' => $design, 'class_id' => $ac['class']])->assertRedirect();
        $issued = DB::table('id_cards')->whereIn('person_id', DB::table('people')->where('surname', 'like', 'BulkCard%')->pluck('id'))->get();
        $this->assertCount(3, $issued);
        $this->assertSame($ac['class'] ? 'Ops card '.$a : null, json_decode($issued[0]->snapshot, true)['class']);
        $this->get('/cards/print?ids[]='.$issued[0]->id.'&ids[]='.$issued[1]->id)->assertOk();
        // Teacher has no card rights.
        $this->as('teacher');
        $this->get('/cards')->assertForbidden();
        $this->get('/operations')->assertOk()->assertDontSee('Identity cards');
        // Linked user sees their own digital card.
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $issued[0]->person_id)->update(['user_id' => $user->id]);
        $this->get('/cards/mine')->assertOk()->assertSee($issued[0]->number)->assertSee('<svg', false);
    }
}
