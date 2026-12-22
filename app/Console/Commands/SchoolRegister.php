<?php

namespace App\Console\Commands;

use App\LearnerNumber;
use App\Models\User;
use App\Registry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Loads NSUBEB's school register (owner, 21 December 2026): one row per school with its state, LGA, political ward and
 * "PRY name (code)" or "JSS name (code)". The "na " before a value is dropped. Each school is a new entry whose code is
 * the official school code of the register, put in its ward (resources/school-register-wards.php), with the classes
 * its type gives. It replaces the earlier list: with --retire-others every other school closes, with every person
 * still in it, and the sample people of the offices are archived too; nothing is deleted. A second run adds only the
 * codes that are not there yet.
 */
class SchoolRegister extends Command
{
    protected $signature = 'nsubeb:school-register {file : The Excel register} {--retire-others : Close every school not in the register, and archive the sample people} {--dry-run : Show what would change without writing}';

    protected $description = 'Load the NSUBEB school register with official school codes (dev and test only)';

    const SOURCE = 'NSUBEB school register with codes, December 2026';

    const LGA = ['Akwanga' => 'LGEA-AKWANGA', 'Awe' => 'LGEA-AWE', 'Doma' => 'LGEA-DOMA', 'Karu' => 'LGEA-KARU', 'Keana' => 'LGEA-KEANA', 'Keffi' => 'LGEA-KEFFI', 'Kokona' => 'LGEA-KOKONA', 'Lafia' => 'LGEA-LAFIA', 'Nasarawa' => 'LGEA-NASARAWA', 'Nasarawa Eggon' => 'LGEA-NASARAWA-EGGON', 'Obi' => 'LGEA-OBI', 'Toto' => 'LGEA-TOTO', 'Wamba' => 'LGEA-WAMBA'];

    /** "na Lafia LGA" gives "Lafia LGA". */
    public static function clean(mixed $v): string
    {
        return trim(preg_replace(['/^na\s+/i', '/\s+/'], ['', ' '], trim((string) $v)));
    }

    /** Short forms that stay in capitals, and small words, in the names of the register. */
    const CAPS = ['RCM', 'CMS', 'SUM', 'IDP', 'ECWA', 'SDA', 'LSB', 'UBEC', 'UBE', 'LGEA', 'NKST', 'COCIN', 'ERCC', 'UMCA', 'UNICEF'];

    /** "Rcm Transferred Primary School Doma" gives "RCM Transferred Primary School Doma"; "Takalafiya Il" gives "Takalafiya II". */
    public static function tidy(string $name): string
    {
        $name = preg_replace(['/\s+/', '/(\w)- (\w)/', '/ Il$/', '/\bNurseryprimary\b/i'], [' ', '$1-$2', ' II', 'Nursery/Primary'], trim($name));
        $words = explode(' ', $name);
        foreach ($words as $i => $w) {
            if (in_array(strtoupper($w), self::CAPS, true)) {
                $words[$i] = strtoupper($w);
            } elseif ($i > 0 && in_array($w, ['And', 'Of', 'The', 'For'], true)) {
                $words[$i] = strtolower($w);
            }
        }

        return implode(' ', $words);
    }

    /** [type, name, code] from "PRY LGEA Primary School Akwanga (25010012)". */
    public static function school(string $cell): ?array
    {
        return preg_match('/^(PRY|JSS)\s+(.+?)\s*\((\d{6,12})\)$/i', self::clean($cell), $m) ? [strtoupper($m[1]), self::tidy(trim($m[2], " ,")), $m[3]] : null;
    }

    /** [classification code, education codes] by type and name. */
    public static function kind(string $type, string $name): array
    {
        $n = strtoupper($name);
        $special = str_contains($n, 'DEAF') || str_contains($n, 'SPECIAL') || str_contains($n, 'BLIND');
        if ($type === 'JSS') {
            return [$special ? 'special-education' : 'junior-secondary', ['education-junior-secondary']];
        }

        return SchoolList::kind($name);
    }

    /** [[row, lgea code, ward as written, type, name, code]], and the rows that could not be read. */
    public static function read(string $file): array
    {
        $r = IOFactory::createReaderForFile($file);
        $r->setReadDataOnly(true);
        $rows = $r->load($file)->getSheet(0)->toArray(null, false, false, false);
        $out = $bad = [];
        foreach ($rows as $i => $row) {
            [$state, $lga, $ward, $cell] = array_map([self::class, 'clean'], array_pad(array_slice($row, 0, 4), 4, ''));
            if ($cell === '' || $i < 2) {
                continue;
            }
            $lgea = self::LGA[preg_replace('/\s+LGA$/i', '', $lga)] ?? null;
            $s = self::school($cell);
            if (! $lgea || ! $s || stripos($state, 'Nasarawa') === false) {
                $bad[] = $i + 1;

                continue;
            }
            $out[] = [$i + 1, $lgea, preg_replace('/\s+Ward$/i', '', $ward), ...$s];
        }

        return [$out, $bad];
    }

    public function handle(): int
    {
        if ($why = DemoSeed::guardEnvironment()) {
            $this->error($why);

            return 1;
        }
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("No file at $file.");

            return 1;
        }
        $platform = User::where('active', 1)->whereIn('id', DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')
            ->where('r.code', 'platform-super-administrator')->whereNull('a.revoked_at')->select('a.user_id'))->orderBy('id')->first();
        if (! $platform) {
            $this->error('Refusing: no active platform administrator.');

            return 1;
        }
        [$rows, $bad] = self::read($file);
        $plan = self::plan($rows);
        $this->table(['LGEA', 'Schools', 'Primary', 'JSS', 'New', 'With a ward'], collect($plan)->groupBy('lgea')->sortKeys()->map(fn ($g, $k) => [$k, $g->count(), $g->where('type', 'PRY')->count(), $g->where('type', 'JSS')->count(), $g->where('new', true)->count(), $g->whereNotNull('zone')->count()])->values()->all());
        $this->line(count($plan).' schools read'.($bad ? '; rows not read: '.implode(', ', $bad) : '').'.');
        if ($this->option('dry-run')) {
            return 0;
        }
        auth()->setUser($platform->fresh());
        $made = 0;
        foreach (collect($plan)->where('new', true)->chunk(100) as $chunk) {
            DB::transaction(function () use ($chunk, $platform, &$made) {
                foreach ($chunk as $s) {
                    $this->add($s, $platform);
                    $made++;
                }
            });
        }
        $made && Registry::audit('schools.registered', ['source' => self::SOURCE, 'schools' => $made]);
        $this->info("$made school(s) added.");
        // A name the register now writes differently (or that was tidied) is renamed, with its history.
        $renamed = 0;
        foreach (collect($plan)->where('new', false) as $s) {
            $u = DB::table('units')->where('code', $s['code'])->first();
            if ($u && $u->name !== $s['name']) {
                DB::transaction(function () use ($u, $s, $platform) {
                    DB::table('units')->where('id', $u->id)->update(['name' => $s['name'], 'updated_at' => now()]);
                    DB::table('unit_history')->insert(['unit_id' => $u->id, 'parent_id' => $u->parent_id, 'name' => $s['name'], 'officer' => $platform->id, 'effective' => now(), 'reason' => 'Name as in the NSUBEB school register', 'details' => json_encode(['event' => 'renamed', 'from' => $u->name])]);
                });
                $renamed++;
            }
        }
        $renamed && Registry::audit('schools.renamed', ['source' => self::SOURCE, 'schools' => $renamed]);
        $this->info("$renamed school name(s) corrected.");
        if ($this->option('retire-others')) {
            $codes = array_column($plan, 'code');
            $this->table(['Retired', 'Count'], collect(DB::transaction(fn () => self::retireOthers($platform, $codes)))->map(fn ($v, $k) => [$k, $v])->values()->all());
        }
        auth()->forgetUser();

        return 0;
    }

    /** One entry per code: lgea, lgea_id, row, type, name, code, kind, levels, zone, new. */
    public static function plan(array $rows): array
    {
        $wards = require resource_path('school-register-wards.php');
        $lgeas = DB::table('units')->where('kind', 'lgea')->whereIn('code', array_values(self::LGA))->pluck('id', 'code');
        $zones = DB::table('zones')->whereIn('unit_id', $lgeas)->get()->mapWithKeys(fn ($z) => [$z->unit_id.'|'.mb_strtolower($z->name) => (int) $z->id]);
        $have = DB::table('units')->whereIn('code', array_column($rows, 5))->pluck('code')->flip();
        $out = [];
        foreach ($rows as [$row, $lgea, $ward, $type, $name, $code]) {
            if (isset($out[$code]) || ! isset($lgeas[$lgea])) {
                continue;
            }
            [$kind, $levels] = self::kind($type, $name);
            $zoneName = $wards[$lgea][$ward] ?? null;
            $out[$code] = ['row' => $row, 'lgea' => $lgea, 'lgea_id' => (int) $lgeas[$lgea], 'type' => $type, 'name' => $name, 'code' => $code, 'kind' => $kind, 'levels' => $levels, 'ward' => $ward,
                'zone' => $zoneName ? ($zones[$lgeas[$lgea].'|'.mb_strtolower($zoneName)] ?? null) : null, 'new' => ! isset($have[$code])];
        }

        return array_values($out);
    }

    private function add(array $s, User $platform): void
    {
        $lgea = DB::table('units')->find($s['lgea_id']);
        app(Registry::class)->create($platform, ['code' => $s['code'], 'name' => $s['name'], 'kind' => 'school', 'parent_id' => $lgea->id, 'lga_id' => $lgea->lga_id, 'classification_id' => DB::table('classifications')->where('code', $s['kind'])->value('id')]);
        $id = (int) DB::table('units')->where('code', $s['code'])->value('id');
        $s['zone'] && DB::table('units')->where('id', $id)->update(['zone_id' => $s['zone']]);
        $catalog = DB::table('catalog')->whereIn('code', ['ownership-public', 'operation-open', ...$s['levels']])->pluck('id', 'code');
        DB::table('school_profiles')->insert(['unit_id' => $id, 'ownership' => $catalog['ownership-public'], 'operation' => $catalog['operation-open'],
            'extra' => json_encode(['list' => self::SOURCE, 'list_rows' => [$s['row']], 'type' => $s['type'], 'ward_in_register' => $s['ward']])]);
        foreach ($s['levels'] as $level) {
            DB::table('school_levels')->insert(['unit_id' => $id, 'education' => $catalog[$level]]);
        }
        LearnerNumber::code($id);
    }

    /**
     * Closes every open school whose code is not in the register, ends the stay of every person still in a closed
     * school, and archives the sample people of the offices, except those who sign in with a demonstration account.
     * Logins left with no right at an open unit are switched off, and Board addresses of sample people go back.
     * Nothing is deleted.
     */
    public static function retireOthers(User $platform, array $codes): array
    {
        $schools = DB::table('units')->where(['kind' => 'school', 'active' => 1])->whereNotIn('code', $codes)->get();
        foreach ($schools as $u) {
            DB::table('units')->where('id', $u->id)->update(['active' => 0, 'updated_at' => now()]);
            DB::table('unit_history')->insert(['unit_id' => $u->id, 'parent_id' => $u->parent_id, 'name' => $u->name, 'officer' => $platform->id, 'effective' => now(), 'reason' => 'Replaced by the NSUBEB school register', 'details' => json_encode(['event' => 'retired', 'active' => 0])]);
        }
        $closed = DB::table('units')->where(['kind' => 'school', 'active' => 0])->pluck('id');
        $inClosed = DB::table('people')->whereNull('archived_at')->where(fn ($q) => $q->whereIn('id', DB::table('enrolments')->whereIn('unit_id', $closed)->where('current', 1)->select('person_id'))
            ->orWhereIn('id', DB::table('postings')->whereIn('unit_id', $closed)->where('current', 1)->select('person_id')))
            ->whereNotIn('id', DB::table('postings as h')->join('units as u', 'u.id', 'h.unit_id')->where('h.current', 1)->where('u.active', 1)->where('u.kind', '!=', 'school')->select('h.person_id'));
        $offices = DB::table('people as p')->leftJoin('users as u', 'u.id', 'p.user_id')->whereNull('p.archived_at')->where('p.extra', 'like', '%"sample":true%')
            ->where(fn ($q) => $q->whereNull('u.email')->orWhere('u.email', 'not like', '%'.DemoSeed::DOMAIN))->select('p.id');
        $people = $inClosed->pluck('id')->merge(DB::table('people')->whereIn('id', $offices)->pluck('id'))->unique()->values();
        $today = today()->toDateString();
        // One time for everyone archived here, so the logins below are found with a query and not a list of ids.
        $stamp = now()->startOfSecond();
        $count = ['schools closed' => $schools->count(), 'people archived' => $people->count()];
        foreach ($people->chunk(2000) as $ids) {
            DB::table('enrolments')->whereIn('person_id', $ids)->where('current', 1)->whereNull('closed_on')->update(['closed_on' => $today]);
            DB::table('postings')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('placements')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('teaching')->whereIn('person_id', $ids)->whereNull('ended')->update(['ended' => $today, 'slot' => null]);
            DB::table('people')->whereIn('id', $ids)->update(['archived_at' => $stamp]);
        }
        $count['board addresses released'] = DB::table('staff_emails')->where('kind', 'board')->whereIn('person_id', DB::table('people')->whereNotNull('archived_at')->where('extra', 'like', '%"sample":true%')->select('id'))->delete();
        $users = DB::table('users')->where('active', 1)->where(fn ($q) => $q->whereIn('id', DB::table('people')->where('archived_at', $stamp)->whereNotNull('user_id')->select('user_id'))
            ->orWhereIn('id', DB::table('assignments')->whereIn('unit_id', $closed)->whereNull('revoked_at')->select('user_id')))
            ->whereNotIn('id', DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->where('u.active', 1)->whereNull('a.revoked_at')
                ->whereNotIn('a.user_id', DB::table('people')->where('archived_at', $stamp)->whereNotNull('user_id')->select('user_id'))->select('a.user_id'))->pluck('id');
        foreach ($users->chunk(2000) as $ids) {
            DB::table('users')->whereIn('id', $ids)->update(['active' => 0, 'remember_token' => null, 'updated_at' => now()]);
        }
        $count['logins switched off'] = $users->count();
        Registry::audit('schools.replaced', $count + ['source' => self::SOURCE]);

        return $count;
    }
}
