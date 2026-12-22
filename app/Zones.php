<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Political wards of a local government, /wards. Each LGEA puts its schools in its wards, so that its figures can be
 * compared ward by ward. Headquarters can do it for every LGEA. A ward only groups schools for figures: it gives nobody
 * any rights. They were first called zones (19 December 2026); the owner asked for the political wards the day after.
 * The table, the right zones.manage and the filter "zone" keep their first name, so saved links and history still work.
 */
class Zones
{
    /** Why a ward was suggested for a school of the NSUBEB list (school_profiles.extra.ward_suggested). */
    const SUGGESTED = [
        'ward' => 'The place in the name of the school is the name of this ward (INEC polling units, 2015).',
        'pu' => 'The place in the name of the school is a polling unit of this ward (INEC polling units, 2015).',
    ];

    public function __construct(private Education $e) {}

    /** The official wards, [LGEA code => names]. */
    public static function official(): array
    {
        return require resource_path('wards.php');
    }

    /** Gives an LGEA its official wards. Sample zones become the first wards and keep their schools. */
    public static function fill(int $lgea, string $code): array
    {
        $names = self::official()[$code] ?? [];
        $have = DB::table('zones')->where('unit_id', $lgea)->pluck('name')->map(fn ($n) => mb_strtolower($n));
        $new = array_values(array_filter($names, fn ($n) => ! $have->contains(mb_strtolower($n))));
        $left = $new;
        foreach (DB::table('zones')->where('unit_id', $lgea)->where('name', 'like', 'Sample % Zone')->orderBy('id')->pluck('id') as $id) {
            $left && DB::table('zones')->where('id', $id)->update(['name' => array_shift($left), 'updated_at' => now()]);
        }
        DB::table('zones')->insert(array_map(fn ($n) => ['unit_id' => $lgea, 'name' => $n, 'created_at' => now(), 'updated_at' => now()], $left));
        $new && Registry::audit('zone.created', ['lgea' => $lgea, 'names' => $new, 'source' => 'INEC 2015']);

        return $new;
    }

    /** "Sample Lafia Gayam Primary School". A ward with several names lends its first. */
    public static function sampleName(string $lga, string $ward, string $kind): string
    {
        $ward = trim(explode('/', $ward)[0]);

        return 'Sample '.(str_starts_with($ward, $lga) ? $ward : "$lga $ward")." $kind";
    }

    private static function lgeas()
    {
        return app(Registry::class)->units(auth()->user(), 'zones.manage')->where('units.kind', 'lgea')->orderBy('units.name')->get(['units.id', 'units.name']);
    }

    /** The open schools of an LGEA; suggested holds why a ward was suggested, until the LGEA confirms it. */
    private static function schools(int $lgea)
    {
        return DB::table('units')->leftJoin('school_profiles as sp', 'sp.unit_id', 'units.id')->where(['units.kind' => 'school', 'units.active' => 1, 'units.parent_id' => $lgea])->orderBy('units.name')
            ->get(['units.id', 'units.name', 'units.zone_id', DB::raw("JSON_UNQUOTE(JSON_EXTRACT(sp.extra, '$.ward_suggested')) as suggested")])
            ->each(fn ($s) => $s->suggested = $s->suggested === 'null' ? null : $s->suggested);
    }

    /** The LGEA has looked at the ward of these schools: it is no longer only suggested. */
    private static function confirmed(array $ids): void
    {
        foreach (DB::table('school_profiles')->whereIn('unit_id', $ids)->where('extra', 'like', '%"ward_suggested"%')->get(['unit_id', 'extra']) as $p) {
            $extra = json_decode($p->extra, true);
            unset($extra['ward_suggested']);
            DB::table('school_profiles')->where('unit_id', $p->unit_id)->update(['extra' => json_encode($extra)]);
        }
    }

    public function index(Request $r)
    {
        $lgeas = self::lgeas();
        abort_if($lgeas->isEmpty(), 403);
        abort_if($r->filled('lgea') && ! $lgeas->contains('id', $r->integer('lgea')), 403);
        $lgea = $lgeas->firstWhere('id', $r->integer('lgea')) ?? ($lgeas->count() === 1 ? $lgeas->first() : null);

        return view('zones', ['lgeas' => $lgeas, 'lgea' => $lgea, 'zones' => $lgea ? DB::table('zones')->where('unit_id', $lgea->id)->orderBy('name')->get() : collect(), 'schools' => $lgea ? self::schools((int) $lgea->id) : collect()]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:add,rename,delete,assign,group,confirm', 'lgea' => 'required|integer']);
        $lgea = (int) $d['lgea'];
        abort_unless(self::lgeas()->contains('id', $lgea), 403);
        $message = DB::transaction(function () use ($r, $d, $lgea) {
            DB::table('units')->where('id', $lgea)->lockForUpdate()->first();
            if ($d['action'] === 'add') {
                return $this->add($lgea, (string) $r->validate(['names' => 'required|string|max:1000'], ['names.required' => 'Write the name of a ward.'])['names']);
            }
            if ($d['action'] === 'group' || $d['action'] === 'confirm') {
                $g = $r->validate(['schools' => 'required|array|max:2000', 'schools.*' => 'integer', 'zone' => $d['action'] === 'group' ? 'required' : 'nullable'],
                    ['schools.required' => 'Tick the schools first.', 'zone.required' => 'Choose the ward of the ticked schools.']);

                return $d['action'] === 'group' ? $this->group($lgea, array_map('intval', $g['schools']), (string) $g['zone']) : $this->confirm($lgea, array_map('intval', $g['schools']));
            }
            if ($d['action'] === 'assign') {
                return $this->assign($lgea, $r->validate(['zone' => 'required|array|max:2000', 'zone.*' => 'nullable|integer'])['zone']);
            }
            $zone = DB::table('zones')->where('unit_id', $lgea)->find($r->validate(['id' => 'required|integer'])['id']);
            abort_unless($zone, 404);
            if ($d['action'] === 'rename') {
                $name = $this->tidy((string) $r->validate(['name' => 'required|string|max:80'])['name']);
                $this->e->check(! DB::table('zones')->where(['unit_id' => $lgea, 'name' => $name])->where('id', '!=', $zone->id)->exists(), "There is already a ward called $name.");
                DB::table('zones')->where('id', $zone->id)->update(['name' => $name, 'updated_at' => now()]);
                Registry::audit('zone.renamed', ['lgea' => $lgea, 'zone' => $zone->id, 'from' => $zone->name, 'to' => $name]);

                return "$zone->name is now $name.";
            }
            $schools = DB::table('units')->where('zone_id', $zone->id)->update(['zone_id' => null]);
            DB::table('zones')->where('id', $zone->id)->delete();
            Registry::audit('zone.deleted', ['lgea' => $lgea, 'name' => $zone->name, 'schools' => $schools]);

            return "$zone->name deleted.".($schools ? " Its $schools ".\Illuminate\Support\Str::plural('school', $schools).' now '.($schools === 1 ? 'has' : 'have').' no zone.' : '');
        });

        return redirect("/wards?lgea=$lgea")->with('status', $message);
    }

    private function tidy(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $this->e->check(preg_match("/^[\p{L}0-9][\p{L}\p{M}0-9 '().\/&-]{1,59}$/u", $name), 'A ward name has 2 to 60 letters or numbers.');

        return $name;
    }

    private function add(int $lgea, string $names): string
    {
        $new = collect(preg_split('/[,;\n\r]+/', $names))->filter(fn ($n) => trim($n) !== '')->map(fn ($n) => $this->tidy($n))->unique(fn ($n) => mb_strtolower($n))->values();
        $this->e->check($new->isNotEmpty(), 'Write the name of a ward.');
        $have = DB::table('zones')->where('unit_id', $lgea)->pluck('name')->map(fn ($n) => mb_strtolower($n));
        $new = $new->reject(fn ($n) => $have->contains(mb_strtolower($n)))->values();
        $this->e->check($new->isNotEmpty(), 'Those wards are already there.');
        $this->e->check($have->count() + $new->count() <= 30, 'A local government can have at most 30 wards.');
        DB::table('zones')->insert($new->map(fn ($n) => ['unit_id' => $lgea, 'name' => $n, 'created_at' => now(), 'updated_at' => now()])->all());
        Registry::audit('zone.created', ['lgea' => $lgea, 'names' => $new]);

        return $new->count().' '.\Illuminate\Support\Str::plural('ward', $new->count()).' added. Now choose the ward of each school.';
    }

    /** Puts the ticked schools in one ward ('none': in no ward). Their ward is then confirmed. */
    private function group(int $lgea, array $ids, string $zone): string
    {
        $to = $zone === 'none' ? null : (int) $zone;
        $this->e->check($to === null ? $zone === 'none' : DB::table('zones')->where(['unit_id' => $lgea, 'id' => $to])->exists(), 'Choose wards of this local government.');
        $schools = self::schools($lgea)->whereIn('id', $ids);
        $this->e->check($schools->count() === count(array_unique($ids)), 'Choose schools of this local government.');
        $moved = $schools->filter(fn ($s) => ($s->zone_id === null ? null : (int) $s->zone_id) !== $to)->pluck('id')->all();
        $moved && DB::table('units')->whereIn('id', $moved)->update(['zone_id' => $to, 'updated_at' => now()]);
        self::confirmed($schools->pluck('id')->all());
        Registry::audit('zone.schools', ['lgea' => $lgea, 'zone' => $to, 'schools' => $schools->pluck('id')->values(), 'changed' => count($moved)]);
        $n = $schools->count();
        $name = $to ? DB::table('zones')->where('id', $to)->value('name') : null;

        return "$n ".\Illuminate\Support\Str::plural('school', $n).($name ? " now in $name." : ' now without a ward.');
    }

    /** The suggested ward of the ticked schools is right. */
    private function confirm(int $lgea, array $ids): string
    {
        $schools = self::schools($lgea)->whereIn('id', $ids)->filter(fn ($s) => $s->suggested && $s->zone_id);
        $this->e->check($schools->isNotEmpty(), 'None of the ticked schools has a suggested ward.');
        self::confirmed($schools->pluck('id')->all());
        Registry::audit('zone.confirmed', ['lgea' => $lgea, 'schools' => $schools->pluck('id')->values()]);
        $n = $schools->count();

        return "The ward of $n ".\Illuminate\Support\Str::plural('school', $n).' is confirmed.';
    }

    /** school => zone, or empty for none. */
    private function assign(int $lgea, array $choice): string
    {
        $zones = DB::table('zones')->where('unit_id', $lgea)->pluck('id')->map(fn ($id) => (int) $id);
        $n = 0;
        foreach (self::schools($lgea) as $s) {
            if (! array_key_exists($s->id, $choice)) {
                continue;
            }
            $zone = (int) $choice[$s->id] ?: null;
            $this->e->check(! $zone || $zones->contains($zone), 'Choose wards of this local government.');
            if ($zone !== ($s->zone_id === null ? null : (int) $s->zone_id)) {
                DB::table('units')->where('id', $s->id)->update(['zone_id' => $zone, 'updated_at' => now()]);
                self::confirmed([(int) $s->id]);
                $n++;
            }
        }
        $n && Registry::audit('zone.schools', ['lgea' => $lgea, 'changed' => $n]);

        return $n ? "$n ".\Illuminate\Support\Str::plural('school', $n).' updated.' : 'Nothing was changed.';
    }
}
