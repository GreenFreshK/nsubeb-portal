<?php

namespace Tests;

use App\Barcode;
use App\CertificateArt;
use App\Console\Commands\DemoSeed;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Graduation from Primary 6 and JSS 3, the certificates, and the public check of their codes. */
class CertificateTest extends OperationsTestCase
{
    private int $school;

    private int $junior;

    private int $old;

    private int $new;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->school = $this->id('NS-LAF-001');
        $this->junior = $this->id('NS-KRU-003');
        $this->old = $this->id('2025-2026', 'catalog');
        $this->new = $this->id('2026-2027', 'catalog');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function guest()
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function classId(string $name, ?int $session = null, ?int $school = null): ?int
    {
        return DB::table('class_groups')->where(['unit_id' => $school ?? $this->school, 'session' => $session ?? $this->old, 'name' => $name])->value('id');
    }

    private function pupils(int $class): array
    {
        return DB::table('placements')->where(['class_id' => $class, 'current' => 1])->orderBy('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all();
    }

    private function decide(string $action, int $school, int $class, array $people, array $more = [])
    {
        return $this->from('/promotions')->post('/promotions', ['action' => $action, 'school' => $school, 'class' => $class, 'people' => $people] + $more);
    }

    private function paper(int $person, bool $live = true): ?object
    {
        return DB::table('certificates')->where('person_id', $person)->when($live, fn ($q) => $q->where('live', 1))->orderByDesc('id')->first();
    }

    private function act(string $action, int $id, array $more = [])
    {
        return $this->from('/graduates')->post('/graduates', ['action' => $action, 'id' => $id] + $more);
    }

    public function test_a_graduate_gets_a_certificate_anybody_can_check_and_goes_on_to_jss_one(): void
    {
        $six = $this->pupils($this->classId('Primary 6'));
        $this->login('lep.head');
        $this->get('/promotions?class='.$this->classId('Primary 6'))->assertOk()->assertSee('Graduated')->assertSee('go on to JSS 1 in another school')->assertSee('Each gets a certificate');
        $this->decide('completed', $this->school, $this->classId('Primary 6'), $six, ['next_school' => $this->junior])->assertSessionHasNoErrors();
        $this->assertStringContainsString('certificates are ready', session('status'));
        $this->assertSame(count($six), DB::table('certificates')->where('live', 1)->count());
        [$a, $b, $c] = $six;
        $paper = $this->paper($a);
        $p = DB::table('people')->find($a);
        $code = Crypt::decryptString($paper->code);
        $this->assertMatchesRegularExpression('#^[A-Z0-9]+/'.today()->year.'/PRI/\d{6}$#', $paper->number);
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{12}$/', $code);
        $this->assertStringNotContainsString($code, $paper->snapshot);
        $this->assertSame(count($six), DB::table('certificates')->distinct()->count('number'));
        $body = json_decode($paper->snapshot);
        $this->assertStringContainsString($p->surname, $body->name);
        $this->assertSame(['2025/2026', '2026', true], [$body->session, $body->year, $body->sample]);

        // The school sees and prints it; the page has no more than the drawing.
        $this->get('/graduates')->assertOk()->assertSee($paper->number)->assertSee($p->identifier)->assertSee('Not in the next school yet');
        $this->get("/certificates/$paper->id")->assertOk()->assertSee("/certificates/$paper->id/image", false);
        $svg = $this->get("/certificates/$paper->id/image")->assertOk()->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($svg));
        foreach ([$body->name, $paper->number, implode('-', str_split($code, 4)), 'SAMPLE'] as $text) {
            $this->assertStringContainsString(e($text), $svg);
        }
        $pdf = $this->get('/certificates/pdf?'.http_build_query(['ids' => [$paper->id, $this->paper($b)->id]]))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('#/Type /Page\b(?!s)#', $pdf));
        $this->from('/graduates')->get('/certificates/pdf')->assertSessionHasErrors();

        // The graduate can still sign in and has it; nobody else gets in.
        $this->assertSame(1, (int) DB::table('users')->where('id', $p->user_id)->value('active'));
        $this->flushSession()->actingAs(User::findOrFail($p->user_id));
        $this->get('/my-record')->assertOk()->assertSee('Primary Education, 2025/2026');
        $this->get("/certificates/$paper->id/image")->assertOk();
        $this->get('/certificates/'.$this->paper($b)->id)->assertNotFound();
        $this->get('/certificates/pdf?ids[]='.$this->paper($b)->id)->assertNotFound();
        $this->get('/graduates')->assertForbidden();
        $this->login('gjk.emis');
        $this->get("/certificates/$paper->id")->assertNotFound();
        $this->act('replace', $paper->id)->assertForbidden();

        // Anybody can check the code, typed as on the paper or scanned.
        $this->guest()->get('/verify')->assertOk()->assertSee('Check a certificate');
        $this->get('/verify?code='.strtolower(implode('-', str_split($code, 4))))->assertRedirect("/verify/certificate/$code");
        $this->get("/verify/certificate/$code")->assertOk()->assertSee('This certificate is genuine')->assertSee($body->name)->assertSee($paper->number)->assertSee('sample data')->assertDontSee($p->identifier);
        $this->get('/verify/certificate/ABCDEFGHJKMN')->assertOk()->assertSee('No certificate has this code');
        $this->assertSame(['valid', 'unknown'], DB::table('certificate_checks')->orderBy('id')->pluck('result')->all());
        $this->get("/certificates/$paper->id")->assertRedirect();

        // JSS 1 takes them in with the same ID. The primary certificate stays, and the old school sees where they are.
        $this->login('gjk.emis');
        $this->from('/promotions')->post('/promotions', ['action' => 'accept', 'school' => $this->junior, 'people' => [$a], 'to_level' => $this->id('level-junior-secondary-1', 'catalog')])->assertSessionHasNoErrors();
        $this->assertSame($p->identifier, DB::table('people')->where('id', $a)->value('identifier'));
        $this->get("/certificates/$paper->id")->assertOk();
        $this->login('lep.head');
        $this->get('/graduates?state=next')->assertOk()->assertSee($p->identifier)->assertSee('In ')->assertDontSee(DB::table('people')->where('id', $b)->value('identifier'));

        // Taking a graduation back cancels its certificate. Deciding again gives a new one.
        $gone = $this->paper($c);
        $this->from('/promotions')->post('/promotions', ['action' => 'undo', 'school' => $this->school, 'id' => $gone->promotion_id])->assertSessionHasNoErrors();
        $this->assertNull($this->paper($c));
        $this->guest()->get('/verify/certificate/'.Crypt::decryptString($gone->code))->assertOk()->assertSee('was cancelled')->assertDontSee(json_decode($gone->snapshot)->name);
        $this->login('lep.head');
        $this->decide('completed', $this->school, $this->classId('Primary 6'), [$c])->assertSessionHasNoErrors();
        $this->assertNotSame($gone->number, $this->paper($c)->number);
    }

    public function test_certificates_are_replaced_or_cancelled_and_jss_three_completes_basic_education(): void
    {
        $six = array_slice($this->pupils($this->classId('Primary 6')), 0, 2);
        [$a, $b] = $six;
        $this->login('lep.head');
        $this->decide('completed', $this->school, $this->classId('Primary 6'), $six, ['next_school' => $this->junior])->assertSessionHasNoErrors();
        // A corrected name needs a new certificate; the old one shows that it was replaced.
        $first = $this->paper($a);
        DB::table('people')->where('id', $a)->update(['first_name' => "Na'omi", 'middle_name' => "\u{198}aura"]);
        $this->assertStringNotContainsString("Na'omi", $this->paper($a)->snapshot);
        $this->act('replace', $first->id)->assertSessionHasNoErrors();
        $second = $this->paper($a);
        $this->assertStringContainsString("Na'omi \u{198}aura", json_decode($second->snapshot)->name);
        $this->assertSame(['replaced', $second->id], [DB::table('certificates')->find($first->id)->state, DB::table('certificates')->find($first->id)->replaced_by]);
        $this->act('replace', $first->id)->assertSessionHasErrors();
        $this->get("/certificates/$first->id/image")->assertNotFound();
        $this->get("/certificates/pdf?ids[]=$second->id")->assertOk();
        // Only headquarters cancels, with a reason, and only headquarters gives it again.
        $this->act('cancel', $second->id, ['reason' => 'Wrong learner'])->assertForbidden();
        $this->login('hq.admin');
        $this->get('/graduates')->assertOk()->assertSee('Cancel a certificate');
        $this->act('cancel', $second->id)->assertSessionHasErrors();
        $this->act('cancel', $second->id, ['reason' => 'Wrong learner'])->assertSessionHasNoErrors();
        $this->guest()->get('/verify/certificate/'.Crypt::decryptString($second->code))->assertSee('was cancelled');
        $this->guest()->get('/verify/certificate/'.Crypt::decryptString($first->code))->assertSee('no longer valid');
        $this->login('lep.head');
        $this->act('replace', $second->id)->assertForbidden();
        $this->act('missing', 0)->assertSessionHasNoErrors();
        $this->assertNull($this->paper($a));
        $this->login('hq.admin');
        $this->act('replace', $second->id)->assertSessionHasNoErrors();
        $this->assertNotNull($this->paper($a));

        // JSS 3 is the end of basic education: a second certificate beside the first one, and no next school.
        $this->login('gjk.emis');
        $this->from('/promotions')->post('/promotions', ['action' => 'accept', 'school' => $this->junior, 'people' => $six, 'to_level' => $this->id('level-junior-secondary-3', 'catalog')])->assertSessionHasNoErrors();
        DB::table('catalog')->insert(['type' => 'session', 'code' => '2027-2028', 'name' => '2027/2028', 'starts' => today()->toDateString(), 'ends' => '2028-07-21', 'status' => 'planned', 'active' => 1]);
        $class = (int) DB::table('placements')->where(['person_id' => $a, 'current' => 1])->value('class_id');
        $this->get("/promotions?class=$class")->assertOk()->assertSee('basic education is complete');
        $this->decide('completed', $this->junior, $class, $six)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('certificates')->where(['person_id' => $a, 'live' => 1])->count());
        $this->assertStringContainsString('/JSS/', $this->paper($a)->number);
        $this->assertSame('Basic Education', json_decode($this->paper($a)->snapshot)->stage);
        $this->get('/graduates?state=complete')->assertOk()->assertSee('Basic education complete')->assertSee($this->paper($b)->number);
    }

    public function test_a_school_with_both_levels_graduates_into_its_own_jss_one_and_headquarters_sets_the_design(): void
    {
        // Headquarters changes the design; what was given stays as it was.
        $this->login('lep.head');
        $this->get('/certificate-design')->assertForbidden();
        [$a, $b, $c, $d] = $this->pupils($this->classId('Primary 6'));
        $this->decide('completed', $this->school, $this->classId('Primary 6'), [$a])->assertSessionHasNoErrors();
        $before = $this->paper($a)->snapshot;
        $this->login('hq.admin');
        $this->get('/certificate-design')->assertOk()->assertSee('Signature of the board')->assertSee('Give a certificate');
        $this->assertNotFalse(simplexml_load_string($this->get('/certificate-design/education-primary/preview')->assertOk()->getContent()));
        $save = fn (array $x) => $this->from('/certificate-design')->post('/certificate-design', $x);
        $form = ['what' => 'education-primary', 'on' => 1, 'title' => 'Primary School Certificate', 'stage' => 'Primary Education', 'statement' => 'finished primary school in {session}.', 'school_title' => 'Head Teacher', 'theme' => 'wine'];
        $save(['theme' => 'pink'] + $form)->assertSessionHasErrors();
        $save($form)->assertSessionHasNoErrors();
        $save(['what' => 'board', 'signer' => 'Test Signatory', 'signer_title' => 'Chairman'])->assertSessionHasNoErrors();
        $this->login('lep.head');
        $this->decide('completed', $this->school, $this->classId('Primary 6'), [$b])->assertSessionHasNoErrors();
        $new = json_decode($this->paper($b)->snapshot);
        $this->assertSame(['Primary School Certificate', 'finished primary school in 2025/2026.', 'wine', 'Test Signatory', 'Chairman'], [$new->title, $new->statement, $new->theme, $new->signer, $new->signer_title]);
        $this->assertSame($before, $this->paper($a)->snapshot);
        // Switched off: graduates without a certificate, who can get one later.
        $this->login('hq.admin');
        $save(array_diff_key($form, ['on' => 1]))->assertSessionHasNoErrors();
        $this->decide('completed', $this->school, $this->classId('Primary 6'), [$c])->assertSessionHasNoErrors();
        $this->assertNull($this->paper($c));
        $save($form)->assertSessionHasNoErrors();
        $this->get('/graduates')->assertOk()->assertSee('1 graduate without a certificate');
        $this->from('/graduates')->post('/graduates', ['action' => 'missing'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->paper($c));

        // A basic school has JSS 1 itself: moving there is a graduation too, and leaving for another school stays possible.
        $kind = DB::table('classifications')->where('code', 'combined-basic')->value('id');
        DB::table('units')->where('id', $this->school)->update(['classification_id' => $kind]);
        DB::table('school_levels')->insertOrIgnore(['unit_id' => $this->school, 'education' => $this->id('education-junior-secondary', 'catalog')]);
        $this->login('lep.head');
        $this->get('/promotions?class='.$this->classId('Primary 6'))->assertOk()->assertSee('Graduate and move to JSS 1')->assertSee('Graduate and leave');
        $this->decide('promoted', $this->school, $this->classId('Primary 6'), [$d])->assertSessionHasNoErrors();
        $this->assertStringContainsString('The certificate is ready', session('status'));
        $this->assertSame([$d], $this->pupils($this->classId('JSS 1', $this->new)));
        $this->assertNotNull($this->paper($d));
        $this->get('/graduates?state=next')->assertOk()->assertSee($this->paper($d)->number);
        // Primary 2 to Primary 3 is no graduation.
        $one = $this->pupils($this->classId('Primary 2A'))[0];
        $this->decide('promoted', $this->school, $this->classId('Primary 2A'), [$one])->assertSessionHasNoErrors();
        $this->assertNull($this->paper($one));
    }

    public function test_the_barcode_follows_code_128(): void
    {
        foreach (Barcode::WIDTHS as $w) {
            $this->assertSame([6, 11, 0], [strlen($w), array_sum(str_split($w)), ((int) $w[0] + (int) $w[2] + (int) $w[4]) % 2]);
        }
        $this->assertCount(106, array_unique(Barcode::WIDTHS));
        // Reads the bars back: start B, the letters, the check number and the stop.
        $text = '7K4M-Q2XD-9HTB';
        [$bars, $total] = Barcode::bars($text);
        $row = str_repeat('0', $total);
        foreach ($bars as [$x, $w]) {
            $row = substr_replace($row, str_repeat('1', $w), $x, $w);
        }
        preg_match_all('/1+|0+/', $row, $runs);
        $widths = implode('', array_map('strlen', $runs[0]));
        $this->assertStringEndsWith(Barcode::STOP, $widths);
        $values = array_map(fn ($w) => array_search($w, Barcode::WIDTHS, true), str_split(substr($widths, 0, -7), 6));
        $this->assertSame(104, array_shift($values));
        $check = array_pop($values);
        $this->assertSame($text, implode('', array_map(fn ($v) => chr($v + 32), $values)));
        $this->assertSame($check, (104 + array_sum(array_map(fn ($v, $i) => $v * ($i + 1), $values, array_keys($values)))) % 103);
        $this->assertSame(['green', 'navy', 'wine'], array_keys(CertificateArt::THEMES));
    }
}
