<?php

namespace App\Console\Commands;

use App\LearnerNumber;
use App\Models\User;
use App\Registry;
use App\Zones;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Loads NSUBEB's own list of public primary schools (owner, 21 December 2026): one row per school, with its LGEA and
 * name (columns B and C of the sheet "Enrol by Class", from row 6). Names are put in normal case and the known typing
 * errors are mended; a name that comes twice in one LGEA is one school. Each school gets a provisional code
 * (NSB-AKW-0001), its classes by its name, and a ward suggested from the INEC 2015 polling units
 * (resources/school-wards.php), which the LGEA confirms at /wards. With --retire-samples the sample schools close, with
 * every person still in them; nothing is deleted. Running it again adds only the schools that are not there yet.
 */
class SchoolList extends Command
{
    protected $signature = 'nsubeb:school-list {file : The Excel list} {--retire-samples : Also close the sample schools and the people in them} {--dry-run : Show what would change without writing}';

    protected $description = 'Load the NSUBEB list of public primary schools (dev and test only)';

    const SOURCE = 'NSUBEB list of public primary schools, December 2026';

    const LGA = ['AKWANGA' => 'AKW', 'AWE' => 'AWE', 'DOMA' => 'DOM', 'KARU' => 'KRU', 'KEANA' => 'KEA', 'KEFFI' => 'KEF', 'KOKONA' => 'KOK', 'LAFIA' => 'LAF', 'NASARAWA' => 'NAS', 'NASARAWA-EGGON' => 'NEG', 'OBI' => 'OBI', 'TOTO' => 'TOT', 'WAMBA' => 'WAM'];

    /** Typing errors in the list, mended on the way in. */
    const MEND = ['SCHIOOL' => 'SCHOOL', 'PRIAMRY' => 'PRIMARY', 'CNTRE' => 'CENTRE', 'CENTER' => 'CENTRE', 'NUSERY' => 'NURSERY'];

    /** Words that stay in capitals. */
    const CAPS = ['LGEA', 'RCM', 'SUM', 'CMS', 'ECWA', 'SDA', 'LSB', 'UBE', 'ECCDE', 'II', 'III', 'IV', 'VI'];

    const SMALL = ['for', 'the', 'of', 'and'];

    /** "LGEA PRIAMRY SCHOOL, ANGWAN BAKO" gives "LGEA Primary School, Angwan Bako". */
    public static function name(string $raw): string
    {
        $s = trim(preg_replace('/\s+/', ' ', strtoupper($raw)));
        $s = preg_replace('/\s*,\s*/', ', ', $s);
        $s = preg_replace_callback('/[A-Z]+/', fn ($m) => self::MEND[$m[0]] ?? $m[0], $s);
        $first = true;

        return preg_replace_callback("/[A-Z][A-Z'.]*/", function ($m) use (&$first) {
            $w = $m[0];
            $bare = rtrim($w, '.');
            $out = in_array($bare, self::CAPS, true) || strlen($bare) === 1 || str_contains($bare, '.') ? $w
                : (! $first && in_array(strtolower($w), self::SMALL, true) ? strtolower($w) : ucfirst(strtolower($w)));
            $first = false;

            return $out;
        }, $s);
    }

    /** [classification code, education codes] by what the name says. */
    public static function kind(string $name): array
    {
        $n = strtoupper($name);
        if (str_contains($n, 'DEAF') || str_contains($n, 'SPECIAL')) {
            return ['special-education', ['education-early-childhood', 'education-primary']];
        }
        if (str_contains($n, 'EARLY CHILD') || (str_contains($n, 'NURSERY') && ! str_contains($n, 'PRIMARY'))) {
            return ['early-childhood', ['education-early-childhood']];
        }

        return ['primary-eccde', ['education-early-childhood', 'education-primary']];
    }

    /** [[lgea key, name as given]] from the sheet. */
    public static function read(string $file): array
    {
        $r = IOFactory::createReaderForFile($file);
        $r->setReadDataOnly(true);
        $r->setReadFilter(new class implements IReadFilter
        {
            public function readCell($c, $row, $w = ''): bool
            {
                return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($c) <= 3;
            }
        });
        $sheet = $r->load($file)->getSheet(0);
        $rows = [];
        foreach ($sheet->rangeToArray('A1:C'.$sheet->getHighestRow(), null, true, false, false) as $i => [, $lga, $name]) {
            $key = strtoupper(str_replace(' ', '-', trim((string) $lga)));
            if ($i >= 3 && isset(self::LGA[$key]) && trim((string) $name) !== '') {
                $rows[] = [$key, trim((string) $name), $i + 1];
            }
        }

        return $rows;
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
        $rows = self::read($file);
        $plan = self::plan($rows);
        $this->table(['LGEA', 'Schools in the list', 'New', 'With a suggested ward'], collect($plan)->groupBy('lgea')->map(fn ($g, $k) => [$k, $g->count(), $g->where('new', true)->count(), $g->whereNotNull('zone')->count()])->values()->all());
        $this->line(count($rows).' rows, '.count($plan).' schools after joining names that came twice.');
        if ($this->option('dry-run')) {
            return 0;
        }
        auth()->setUser($platform->fresh());
        $made = 0;
        foreach (collect($plan)->where('new', true)->chunk(100) as $chunk) {
            DB::transaction(function () use ($chunk, $platform, &$made) {
                foreach ($chunk as $s) {
                    $this->school($s, $platform);
                    $made++;
                }
            });
        }
        $made && Registry::audit('schools.listed', ['source' => self::SOURCE, 'schools' => $made]);
        $this->info("$made school(s) added.");
        if ($this->option('retire-samples')) {
            $this->table(['Sample record', 'Closed'], collect(DB::transaction(fn () => self::retireSamples($platform)))->map(fn ($v, $k) => [$k, $v])->values()->all());
        }
        auth()->forgetUser();

        return 0;
    }

    /** One entry per school: lgea, name, row, code, kind, levels, zone, how, new. */
    public static function plan(array $rows): array
    {
        $wards = is_file(resource_path('school-wards.php')) ? require resource_path('school-wards.php') : [];
        $lgeas = DB::table('units')->where('kind', 'lgea')->whereIn('code', array_map(fn ($k) => "LGEA-$k", array_keys(self::LGA)))->pluck('id', 'code');
        $have = DB::table('units as u')->join('school_profiles as p', 'p.unit_id', 'u.id')->where('u.kind', 'school')->where('p.extra', 'like', '%"list":%')
            ->get(['u.parent_id', 'u.name'])->map(fn ($u) => $u->parent_id.'|'.mb_strtolower($u->name))->flip();
        $used = DB::table('units')->where('code', 'like', 'NSB-%')->pluck('code')->flip();
        $next = [];
        $out = [];
        foreach ($rows as [$key, $raw, $row]) {
            $lgea = $lgeas["LGEA-$key"] ?? null;
            if (! $lgea) {
                continue;
            }
            $name = self::name($raw);
            $id = "$lgea|".mb_strtolower($name);
            if (isset($out[$id])) {
                $out[$id]['rows'][] = $row;

                continue;
            }
            [$kind, $levels] = self::kind($name);
            $ward = $wards["LGEA-$key"][mb_strtolower($name)] ?? null;
            $zone = $ward ? DB::table('zones')->where(['unit_id' => $lgea, 'name' => $ward[0]])->value('id') : null;
            $out[$id] = ['lgea' => "LGEA-$key", 'lgea_id' => (int) $lgea, 'name' => $name, 'rows' => [$row], 'kind' => $kind, 'levels' => $levels, 'zone' => $zone, 'how' => $zone ? $ward[1] : null, 'new' => ! isset($have[$id]), 'prefix' => 'NSB-'.self::LGA[$key].'-'];
        }
        foreach ($out as &$s) {
            if ($s['new']) {
                $n = $next[$s['prefix']] ?? 1;
                while (isset($used[$s['prefix'].sprintf('%04d', $n)])) {
                    $n++;
                }
                $s['code'] = $s['prefix'].sprintf('%04d', $n);
                $next[$s['prefix']] = $n + 1;
            }
        }

        return array_values($out);
    }

    private function school(array $s, User $platform): void
    {
        $lgea = DB::table('units')->find($s['lgea_id']);
        $kind = DB::table('classifications')->where('code', $s['kind'])->value('id');
        app(Registry::class)->create($platform, ['code' => $s['code'], 'name' => $s['name'], 'kind' => 'school', 'parent_id' => $lgea->id, 'lga_id' => $lgea->lga_id, 'classification_id' => $kind]);
        $id = (int) DB::table('units')->where('code', $s['code'])->value('id');
        $s['zone'] && DB::table('units')->where('id', $id)->update(['zone_id' => $s['zone']]);
        $catalog = DB::table('catalog')->whereIn('code', ['ownership-public', 'operation-open', ...$s['levels']])->pluck('id', 'code');
        DB::table('school_profiles')->insert(['unit_id' => $id, 'ownership' => $catalog['ownership-public'], 'operation' => $catalog['operation-open'],
            'extra' => json_encode(['list' => self::SOURCE, 'list_rows' => $s['rows'], 'provisional_code' => true] + ($s['zone'] ? ['ward_suggested' => Zones::SUGGESTED[$s['how']] ?? Zones::SUGGESTED['pu']] : []))]);
        foreach ($s['levels'] as $level) {
            DB::table('school_levels')->insert(['unit_id' => $id, 'education' => $catalog[$level]]);
        }
        LearnerNumber::code($id);
    }

    /**
     * Closes the sample schools (codes NS-, SMP-) and ends the stay of every person still in a closed sample school
     * (NS-, SMP-, DEMO-, DEV-); people of the LGEA and HQ offices stay. Logins whose every right was in those schools are
     * switched off. Board addresses of the sample staff closed here go back: no mailbox was ever made for them. Nothing is deleted.
     */
    public static function retireSamples(User $platform): array
    {
        $sample = fn ($q) => $q->where('code', 'like', 'NS-%')->orWhere('code', 'like', 'SMP-%')->orWhere('code', 'like', 'DEMO-%')->orWhere('code', 'like', 'DEV-%');
        $schools = DB::table('units')->where('kind', 'school')->where('active', 1)->where(fn ($q) => $q->where('code', 'like', 'NS-%')->orWhere('code', 'like', 'SMP-%'))->get();
        foreach ($schools as $u) {
            DB::table('units')->where('id', $u->id)->update(['active' => 0, 'updated_at' => now()]);
            DB::table('unit_history')->insert(['unit_id' => $u->id, 'parent_id' => $u->parent_id, 'name' => $u->name, 'officer' => $platform->id, 'effective' => now(), 'reason' => 'Sample school closed: the real schools are loaded', 'details' => json_encode(['event' => 'retired', 'active' => 0])]);
        }
        $units = DB::table('units')->where('kind', 'school')->where('active', 0)->where($sample)->pluck('id');
        $people = DB::table('people')->whereNull('archived_at')->where(fn ($q) => $q->whereIn('id', DB::table('enrolments')->whereIn('unit_id', $units)->where('current', 1)->select('person_id'))
            ->orWhereIn('id', DB::table('postings')->whereIn('unit_id', $units)->where('current', 1)->select('person_id')))
            ->whereNotIn('id', DB::table('postings as h')->join('units as u', 'u.id', 'h.unit_id')->where('h.current', 1)->where('u.active', 1)->whereNotIn('u.kind', ['school'])->select('h.person_id'))
            ->pluck('id');
        $today = today()->toDateString();
        $count = ['schools' => $schools->count(), 'people' => $people->count()];
        foreach ($people->chunk(2000) as $ids) {
            DB::table('enrolments')->whereIn('person_id', $ids)->where('current', 1)->whereNull('closed_on')->update(['closed_on' => $today]);
            DB::table('postings')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('placements')->whereIn('person_id', $ids)->where('current', 1)->update(['current' => null, 'ends' => $today]);
            DB::table('teaching')->whereIn('person_id', $ids)->whereNull('ended')->update(['ended' => $today, 'slot' => null]);
            DB::table('people')->whereIn('id', $ids)->update(['archived_at' => now()]);
        }
        $count['board_addresses_released'] = DB::table('staff_emails')->where('kind', 'board')->whereIn('person_id', $people)->whereIn('person_id', DB::table('people')->where('extra', 'like', '%"sample":true%')->select('id'))->delete();
        $closed = DB::table('units')->where('active', 0)->where($sample)->pluck('id');
        $users = DB::table('users')->where('active', 1)->whereIn('id', DB::table('assignments')->whereIn('unit_id', $closed)->whereNull('revoked_at')->select('user_id'))
            ->whereNotIn('id', DB::table('assignments')->whereNotIn('unit_id', $closed)->whereNull('revoked_at')->select('user_id'))->pluck('id');
        DB::table('users')->whereIn('id', $users)->update(['active' => 0, 'remember_token' => null, 'updated_at' => now()]);
        $count['logins'] = $users->count();
        Registry::audit('samples.closed', $count);

        return $count;
    }
}
