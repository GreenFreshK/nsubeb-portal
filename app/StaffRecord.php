<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The record of a member of staff (owner request, 20 December 2026). Staff fill in their own on /my-profile; the
 * school and the offices above it open the same page at /staff/{id}. Four short parts, each saved on its own, and
 * nothing is required at once: the page says what is still missing.
 *
 * Only the office changes names, birth date, gender and teaching/non-teaching, and only the office makes somebody head
 * teacher. When the office has checked a record, its qualifications, appointment and designation are closed to the
 * person until the office opens them again.
 */
class StaffRecord
{
    const STEPS = ['personal' => ['Personal details', 'circle-user'], 'qualifications' => ['Qualifications', 'graduation-cap'], 'appointment' => ['Employment', 'briefcase'], 'work' => ['Work in school', 'school']];

    /** The parts for this person: management staff work in an office, not in a school. */
    public static function steps(object $p): array
    {
        return $p->office ? array_replace(self::STEPS, ['work' => ['Work in the office', 'building-2']]) : self::STEPS;
    }

    // Dates that stay empty until they happen, so they are never counted as missing.
    const DATES = ['first_appointed' => 'first appointment', 'confirmed_on' => 'confirmation', 'promoted_on' => 'last promotion'];

    public function __construct(private Education $e) {}

    // ---- Reading ----------------------------------------------------------------------------------------------

    /** Everything on the record, or null when the person is not posted anywhere. */
    public static function load(int $id): ?object
    {
        $p = DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('units as u', 'u.id', 'h.unit_id')->leftJoin('units as l', 'l.id', 'u.parent_id')
            ->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->leftJoin('catalog as g', 'g.id', 'p.gender')->leftJoin('catalog as r', 'r.id', 'p.religion')->leftJoin('catalog as o', 'o.id', 'h.department')
            ->where(['p.id' => $id, 'p.kind' => 'staff'])->whereNull('p.archived_at')
            ->first(['p.*', 'h.unit_id', 'h.starts as posted', 'h.department as department_id', 'o.name as department', 'u.name as school', 'u.kind as unit_kind', 'l.name as lgea', 'l.id as lgea_id', 'a.id as appointment_id', 'a.work', 'a.designation', 'a.category', 'a.snapshot', 'a.starts as appointed_here', 'g.name as gender_name', 'g.code as gender_code', 'r.code as religion_code', 'r.name as religion_name']);
        if (! $p) {
            return null;
        }
        $p->office = in_array($p->unit_kind, OfficeStaff::KINDS, true);
        $p->d = DB::table('staff_details')->where('person_id', $id)->first() ?? (object) array_fill_keys(['highest', 'higher_type', 'specialization', 'employer', 'rank', 'grade', 'state', 'lga', 'first_place', 'first_appointed', 'confirmed_on', 'promoted_on', 'checked_by', 'checked_at'], null);
        $choices = DB::table('staff_choices as c')->join('catalog as k', 'k.id', 'c.choice')->where('c.person_id', $id)->orderBy('k.position')->orderBy('k.name')->get(['k.id', 'k.type', 'k.name']);
        $p->teaching = $choices->where('type', 'teaching_qualification')->values();
        $p->subjects = $choices->where('type', 'subject')->values();
        $p->names = DB::table('catalog')->whereIn('id', array_filter([$p->d->highest, $p->d->higher_type, $p->d->specialization, $p->d->employer, $p->d->rank, $p->d->grade, $p->work, $p->designation]))->get(['id', 'code', 'name', 'eligible', 'mandatory', 'section'])->keyBy('id');
        $p->board = StaffEmail::board($id);
        $p->photo = DB::table('registry_files as f')->join('catalog as c', 'c.id', 'f.document')->where(['f.person_id' => $id, 'c.code' => 'document-passport'])->orderByDesc('f.created_at')->value('f.id');
        $p->teaches = (bool) ($p->names[$p->work]->eligible ?? false);
        $p->name = trim(preg_replace('/\s+/', ' ', "$p->first_name $p->middle_name $p->surname"));

        return $p;
    }

    /** step => [what is asked => filled in or not]. Only what applies to this person is asked. */
    public static function asked(object $p): array
    {
        $highest = $p->names[$p->d->highest] ?? null;
        $paid = (bool) ($p->names[$p->d->employer]->eligible ?? true);

        return [
            'personal' => ['Passport photo' => $p->photo, 'Phone number' => $p->phone, 'Home address' => $p->address, 'State of origin' => $p->d->state, 'Local government of origin' => $p->d->lga, 'Religion' => $p->religion],
            'qualifications' => ['Highest qualification' => $highest] + ($highest?->section === 'higher' ? ['Type of higher degree' => $p->d->higher_type] : [])
                + ($highest?->mandatory ? ['Teaching qualification' => $p->teaching->isNotEmpty()] : []) + ['Area of specialization' => $p->d->specialization],
            'appointment' => ['Employer' => $p->d->employer] + ($paid ? ['File number' => $p->official] : []) + ['Date of first appointment' => $p->d->first_appointed, 'Place of first appointment' => $p->d->first_place]
                + ($paid ? ['Grade level' => $p->d->grade, 'Rank' => $p->d->rank] : []),
            'work' => ($p->office ? ['Department' => $p->department_id] : []) + ['Designation' => $p->designation] + ($p->teaches ? ['Subjects taught' => $p->subjects->isNotEmpty()] : []),
        ];
    }

    /** Works out again how complete the record is, for the lists. Returns the percentage. */
    public static function measure(int $id): int
    {
        $p = self::load($id);
        if (! $p) {
            return 0;
        }
        $all = array_merge(...array_values(self::asked($p)));
        $complete = (int) floor(100 * count(array_filter($all)) / count($all));
        DB::table('staff_details')->updateOrInsert(['person_id' => $id], ['complete' => $complete]);

        return $complete;
    }

    /** What the office may do with a person at this unit: edit, only read, or null. */
    private function right(int $unit): ?string
    {
        return Ops::can('staff.onboard', $unit) ? 'edit' : (Ops::can('staff.private', $unit) ? 'read' : null);
    }

    /** Whether this officer may open the records at a unit. */
    public static function opens(): array
    {
        $e = app(Education::class);

        return $e->units('staff.onboard')->pluck('units.id')->merge($e->units('staff.private')->pluck('units.id'))->unique()->flip()->all();
    }

    private function mine(): object
    {
        $me = Ops::me();
        abort_unless($me && $me->kind === 'staff', 403);
        $p = self::load((int) $me->id);
        abort_unless($p, 403);

        return $p;
    }

    // ---- Pages ------------------------------------------------------------------------------------------------

    public function own()
    {
        return $this->page($this->mine(), true, false);
    }

    public function show(int $id)
    {
        $p = self::load($id);
        abort_unless($p, 404);
        $right = $this->right((int) $p->unit_id);
        abort_unless($right, 403);
        // Opening your own record here shows the same limits as My record.
        if ((int) $p->user_id === (int) auth()->id()) {
            return redirect('/my-profile');
        }
        Registry::audit('staff.record_viewed', ['person' => $id]);

        return $this->page($p, false, $right === 'edit');
    }

    private function page(object $p, bool $own, bool $office)
    {
        $asked = self::asked($p);
        $all = array_merge(...array_values($asked));
        $keep = [$p->d->highest, $p->d->higher_type, $p->d->specialization, $p->d->employer, $p->d->rank, $p->d->grade, $p->designation, ...$p->teaching->pluck('id'), ...$p->subjects->pluck('id')];
        $lists = collect(['staff_qualification', 'higher_degree', 'teaching_qualification', 'specialization', 'employer', 'staff_rank', 'grade_level', 'designation', 'religion', 'gender', 'work', 'subject'])->mapWithKeys(fn ($type) => [$type => StaffLists::of($type, $keep)]);
        if ($p->office) {
            $lists['designation'] = StaffLists::of('office_designation', [$p->designation]);
        }
        if ($own) {
            $lists['designation'] = $lists['designation']->reject(fn ($x) => self::reserved($x, $p) && (int) $x->id !== (int) $p->designation);
        }

        return view('staff.record', ['steps' => self::steps($p), 'moves' => $office && $p->office ? OfficeStaff::places($this->e) : [], 'p' => $p, 'own' => $own, 'office' => $office, 'edit' => $own || $office, 'closed' => $own && $p->d->checked_at, 'asked' => $asked, 'missing' => array_map(fn ($list) => array_keys(array_filter($list, fn ($v) => ! $v)), $asked),
            'complete' => (int) floor(100 * count(array_filter($all)) / count($all)), 'lists' => $lists, 'states' => config('nigeria.states'), 'action' => $own ? '/my-profile' : "/staff/$p->id",
            'offered' => $p->unit_kind === 'school' ? self::offered((int) $p->unit_id) : [], 'places' => DB::table('units')->where(['kind' => 'school', 'active' => 1, 'parent_id' => $p->unit_kind === 'lgea' ? $p->unit_id : $p->lgea_id])->orderBy('name')->pluck('name'),
            'checker' => $p->d->checked_by ? DB::table('users')->where('id', $p->d->checked_by)->value('name') : null,
            'service' => DB::table('service_history')->where('person_id', $p->id)->get(), 'first' => DB::table('postings')->where('person_id', $p->id)->min('starts') ?? today()->toDateString(),
            'placeNames' => DB::table('units')->whereIn('kind', ['school', 'lgea', 'hq'])->where('active', 1)->orderBy('name')->pluck('name'),
            'history' => DB::table('postings as h')->join('units as u', 'u.id', 'h.unit_id')->leftJoin('catalog as o', 'o.id', 'h.department')->where('h.person_id', $p->id)->orderByDesc('h.starts')->orderByDesc('h.id')->get(['u.name', 'o.name as department', 'h.starts', 'h.ends', 'h.reason', 'h.current'])]);
    }

    // ---- Earlier schools and offices ----------------------------------------------------------------------------

    /**
     * The person adds the schools and offices before the portal; the office confirms them or adds them itself.
     * The postings stay as they are: moves after the start of the portal are made by the office (transfers, moves).
     */
    public function service(Request $r)
    {
        $d = $r->validate(['person' => 'required|integer', 'do' => 'required|in:add,edit,remove,confirm', 'entry' => 'required_unless:do,add|nullable|integer',
            'place' => 'required_if:do,add,edit|nullable|string|max:160', 'role' => 'nullable|string|max:120', 'starts' => 'required_if:do,add,edit|nullable|date_format:Y-m-d',
            'ends' => 'required_if:do,add,edit|nullable|date_format:Y-m-d', 'reason' => 'nullable|string|max:150'],
            ['place.required_if' => 'Write the name of the school or office.', 'starts.required_if' => 'Give the date you started there.', 'ends.required_if' => 'Give the date you left.']);
        $p = self::load((int) $d['person']);
        abort_unless($p, 404);
        $own = (int) $p->user_id === (int) auth()->id();
        $office = ! $own && $this->right((int) $p->unit_id) === 'edit';
        abort_unless($own || $office, 403);
        $row = $d['do'] === 'add' ? null : DB::table('service_history')->where(['id' => $d['entry'], 'person_id' => $p->id])->first();
        abort_unless($d['do'] === 'add' || $row, 404);
        $first = DB::table('postings')->where('person_id', $p->id)->min('starts') ?? today()->toDateString();
        $message = DB::transaction(function () use ($d, $p, $own, $office, $row, $first) {
            if ($d['do'] === 'add' || $d['do'] === 'edit') {
                $this->e->check($d['starts'] <= $d['ends'], 'The date you left comes before the date you started.');
                $this->e->check($d['ends'] <= $first, 'An earlier place ends by '.date('j M Y', strtotime($first)).', where the history in the portal starts. A move after that is made by the office.');
                $this->e->check(! $p->birth || $d['starts'] > $p->birth, 'The start comes before the date of birth.');
                // What the person writes waits for the office, also after a change; what the office writes counts at once.
                $fields = ['place' => trim($d['place']), 'role' => trim($d['role'] ?? '') ?: null, 'starts' => $d['starts'], 'ends' => $d['ends'], 'reason' => trim($d['reason'] ?? '') ?: null,
                    'confirmed_by' => $office ? auth()->id() : null, 'confirmed_at' => $office ? now() : null, 'updated_at' => now()];
                if ($row) {
                    DB::table('service_history')->where('id', $row->id)->update($fields);
                    Registry::audit('staff.service_changed', ['person' => $p->id, 'entry' => $row->id, 'before' => (array) $row, 'self' => $own]);

                    return $fields['place'].' saved.'.($own && $row->confirmed_at ? ' Your office confirms it again.' : '');
                }
                $id = DB::table('service_history')->insertGetId($fields + ['person_id' => $p->id, 'added_by' => auth()->id(), 'created_at' => now()]);
                Registry::audit('staff.service_added', ['person' => $p->id, 'entry' => $id, 'self' => $own]);

                return $fields['place'].' added.';
            }
            if ($d['do'] === 'confirm') {
                abort_unless($office && ! $row->confirmed_at, 403);
                Impersonation::guard('staff.service_confirm');
                DB::table('service_history')->where('id', $row->id)->update(['confirmed_by' => auth()->id(), 'confirmed_at' => now(), 'updated_at' => now()]);
                Registry::audit('staff.service_confirmed', ['person' => $p->id, 'entry' => $row->id]);

                return "$row->place confirmed.";
            }
            // The person takes back what is not confirmed yet; the office may take back anything.
            abort_unless($office || ! $row->confirmed_at, 403);
            DB::table('service_history')->where('id', $row->id)->delete();
            Registry::audit('staff.service_removed', ['person' => $p->id, 'entry' => (array) $row, 'self' => $own]);

            return "$row->place removed.";
        });

        return redirect(($own ? '/my-profile' : "/staff/$p->id").'#service')->with('status', $message);
    }

    /** Only the office makes somebody head teacher, or head of a department. */
    private static function reserved(object $designation, object $p): bool
    {
        return $p->office ? (bool) $designation->eligible : $designation->code === StaffLists::HEAD;
    }

    /** Subjects the school's classes take, shown first. */
    private static function offered(int $school): array
    {
        return DB::table('level_subjects')->where(['unit_id' => $school, 'active' => 1])->distinct()->pluck('subject')->map(fn ($v) => (int) $v)->all();
    }

    public function photo(int $id)
    {
        $p = self::load($id);
        abort_unless($p && $p->photo, 404);
        abort_unless((int) $p->user_id === (int) auth()->id() || $this->right((int) $p->unit_id), 403);

        $bytes = Images::get("registry/$p->photo.jpg");
        abort_unless($bytes !== null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="passport.jpg"', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---- Saving -----------------------------------------------------------------------------------------------

    public function saveOwn(Request $r)
    {
        return $this->save($r, $this->mine(), true);
    }

    public function saveOffice(Request $r, int $id)
    {
        $p = self::load($id);
        abort_unless($p, 404);
        abort_unless($this->right((int) $p->unit_id) === 'edit' && (int) $p->user_id !== (int) auth()->id(), 403);

        return $this->save($r, $p, false);
    }

    private function save(Request $r, object $p, bool $own)
    {
        $step = $r->validate(['step' => 'required|in:'.implode(',', array_keys(self::STEPS)).($own ? '' : ',check,open')])['step'];
        $back = $own ? '/my-profile' : "/staff/$p->id";
        $this->e->check(! ($own && $p->d->checked_at && in_array($step, ['qualifications', 'appointment'], true)), 'Your '.($p->office ? 'office' : 'school').' has checked this part. Ask the '.($p->office ? 'office' : 'school').' to open it when something is wrong.');
        $file = $step === 'personal' ? $this->picture($r) : null;
        DB::transaction(function () use ($r, $p, $own, $step, $file) {
            DB::table('people')->where('id', $p->id)->lockForUpdate()->first();
            DB::table('staff_details')->insertOrIgnore(['person_id' => $p->id, 'created_at' => now()]);
            $before = [DB::table('people')->where('id', $p->id)->first(['first_name', 'middle_name', 'surname', 'birth', 'gender', 'religion', 'phone', 'email', 'address', 'official']), $p->d, $p->teaching->pluck('id'), $p->subjects->pluck('id')];
            match ($step) {
                'personal' => $this->personal($r, $p, $own, $file), 'qualifications' => $this->qualifications($r, $p), 'appointment' => $this->appointment($r, $p), 'work' => $this->work($r, $p, $own),
                'check' => $this->details($p, ['checked_by' => auth()->id(), 'checked_at' => now()]), 'open' => $this->details($p, ['checked_by' => null, 'checked_at' => null]),
            };
            self::measure((int) $p->id);
            Registry::audit('staff.record_saved', ['person' => $p->id, 'part' => $step, 'self' => $own, 'before' => $before]);
        });
        if ($step === 'check' || $step === 'open') {
            return redirect($back)->with('status', $step === 'check' ? "Record of $p->name checked." : "$p->name can change the record again.");
        }
        $steps = array_keys(self::STEPS);
        $next = $steps[array_search($step, $steps, true) + 1] ?? null;

        return redirect($back.'#'.($next ?? 'top'))->with('status', self::steps($p)[$step][0].' saved.')->with('next', $next);
    }

    private function details(object $p, array $d): void
    {
        DB::table('staff_details')->where('person_id', $p->id)->update($d + ['updated_at' => now()]);
    }

    private function choose(object $p, string $type, array $ids): void
    {
        DB::table('staff_choices')->where('person_id', $p->id)->whereIn('choice', DB::table('catalog')->where('type', $type)->select('id'))->delete();
        DB::table('staff_choices')->insert(array_map(fn ($id) => ['person_id' => $p->id, 'choice' => $id], array_values(array_unique($ids))));
    }

    /** An entry of a list, also one that was removed since when the record already has it. */
    private function pick(string $type, $id, $now, string $what): ?int
    {
        if (! $id) {
            return null;
        }
        $this->e->check(StaffLists::of($type, [(int) $now])->contains('id', (int) $id), "Choose the $what from the list.");

        return (int) $id;
    }

    /** The passport as a JPEG of at most 800 pixels, without the details a phone hides in it. */
    private function picture(Request $r): ?string
    {
        $r->validate(['photo' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp|dimensions:min_width=200,min_height=200,max_width=9000,max_height=9000'],
            ['photo.mimes' => 'Use a photo (JPG, PNG or WebP).', 'photo.max' => 'The photo is larger than 10 MB.', 'photo.dimensions' => 'The photo is too small. Use a clear passport photo.', 'photo.uploaded' => 'The photo could not be uploaded. Try a smaller one.']);
        if (! $r->hasFile('photo')) {
            return null;
        }
        try {
            return (string) \Intervention\Image\ImageManager::gd()->read($r->file('photo')->path())->scaleDown(800, 800)->toJpeg(85);
        } catch (\Throwable) {
            $this->e->check(false, 'The photo could not be opened. Choose another one.');
        }
    }

    private function personal(Request $r, object $p, bool $own, ?string $photo): void
    {
        $d = $r->validate(['phone' => ['nullable', 'regex:/^[0-9+() -]{7,25}$/D'], 'email' => 'nullable|email|max:150', 'address' => 'nullable|string|max:160', 'state' => 'nullable|string|max:40', 'lga' => 'nullable|string|max:60', 'religion' => 'nullable|string|max:64'],
            ['phone.regex' => 'Write the phone number with digits only, like 08031234567.']);
        $states = config('nigeria.states');
        $this->e->check(empty($d['state']) || isset($states[$d['state']]), 'Choose the state from the list.');
        $this->e->check(empty($d['lga']) || in_array($d['lga'], $states[$d['state'] ?? ''] ?? [], true), 'Choose the local government of that state.');
        $person = ['phone' => $d['phone'] ?? null, 'address' => $d['address'] ?? null, 'origin' => implode(', ', array_filter([$d['lga'] ?? null, $d['state'] ?? null])) ?: null,
            'religion' => empty($d['religion']) ? null : $this->e->ref('religion', $d['religion'])->id];
        if (! $own) {
            $n = $r->validate(['first_name' => 'required|string|max:60', 'middle_name' => 'nullable|string|max:60', 'surname' => 'required|string|max:60', 'gender' => 'required|string|max:64', 'birth' => 'required|date_format:Y-m-d|after:1900-01-01']);
            $age = Ops::policy((int) $p->unit_id, 'staff_min_age');
            $this->e->check($n['birth'] <= today()->subYears($age)->toDateString(), "The date of birth must make the person at least $age years old.");
            $this->e->check(! $p->d->first_appointed || $n['birth'] < $p->d->first_appointed, 'The date of birth is after the date of first appointment.');
            $person += ['first_name' => trim($n['first_name']), 'middle_name' => trim($n['middle_name'] ?? '') ?: null, 'surname' => trim($n['surname']), 'birth' => $n['birth'], 'gender' => $this->e->ref('gender', $n['gender'])->id];
        }
        StaffEmail::own((int) $p->id, $d['email'] ?? null);
        DB::table('people')->where('id', $p->id)->update($person + ['updated_at' => now()]);
        $this->details($p, ['state' => $d['state'] ?? null, 'lga' => $d['lga'] ?? null]);
        if ($photo) {
            $key = (string) Str::uuid();
            DB::table('registry_files')->insert(['id' => $key, 'unit_id' => $p->unit_id, 'person_id' => $p->id, 'document' => $this->e->ref('document', 'document-passport')->id, 'created_at' => now()]);
            abort_unless(Images::put("registry/$key.jpg", $photo), 500);
        }
    }

    private function qualifications(Request $r, object $p): void
    {
        $d = $r->validate(['highest' => 'required|integer', 'higher_type' => 'nullable|integer', 'teaching' => 'nullable|array|max:20', 'teaching.*' => 'integer|distinct', 'specialization' => 'nullable|integer'], ['highest.required' => 'Choose the highest qualification.']);
        $highest = StaffLists::of('staff_qualification', [$p->d->highest])->firstWhere('id', (int) $d['highest']);
        $this->e->check($highest, 'Choose the highest qualification from the list.');
        $offered = StaffLists::of('teaching_qualification', $p->teaching->pluck('id')->all());
        $teaching = [];
        if ($highest->mandatory) {
            $teaching = array_map('intval', $d['teaching'] ?? []);
            $this->e->check(! array_diff($teaching, $offered->pluck('id')->map(fn ($v) => (int) $v)->all()), 'Choose the teaching qualification from the list.');
        } elseif ($highest->eligible && ($same = $offered->first(fn ($x) => mb_strtolower($x->name) === mb_strtolower($highest->name)))) {
            // NCE as the highest qualification is the teaching qualification too, so it is not asked twice.
            $teaching = [(int) $same->id];
        }
        $this->details($p, ['highest' => $highest->id, 'higher_type' => $highest->section === 'higher' ? $this->pick('higher_degree', $d['higher_type'] ?? null, $p->d->higher_type, 'type of higher degree') : null,
            'specialization' => $this->pick('specialization', $d['specialization'] ?? null, $p->d->specialization, 'area of specialization')]);
        $this->choose($p, 'teaching_qualification', $teaching);
    }

    private function appointment(Request $r, object $p): void
    {
        $dates = array_map(fn () => 'nullable|date_format:Y-m-d|before_or_equal:today', self::DATES);
        $d = $r->validate(['employer' => 'nullable|integer', 'official' => ['nullable', 'string', 'max:64', \Illuminate\Validation\Rule::unique('people', 'official')->ignore($p->id)], 'first_place' => 'nullable|string|max:160', 'grade' => 'nullable|integer', 'rank' => 'nullable|integer'] + $dates,
            ['official.unique' => 'Another member of staff has this file number.'] + collect(self::DATES)->mapWithKeys(fn ($name, $f) => ["$f.before_or_equal" => "The date of $name cannot be in the future."])->all());
        $first = $d['first_appointed'] ?? null;
        $this->e->check(! $first || ! $p->birth || $first > $p->birth, 'The date of first appointment is before the date of birth.');
        foreach (['confirmed_on', 'promoted_on'] as $f) {
            $this->e->check(empty($d[$f]) || ($first && $d[$f] >= $first), $first ? 'The date of '.self::DATES[$f].' is before the date of first appointment.' : 'Give the date of first appointment as well.');
        }
        $employer = $this->pick('employer', $d['employer'] ?? null, $p->d->employer, 'employer');
        $this->details($p, ['employer' => $employer, 'first_place' => trim($d['first_place'] ?? '') ?: null, 'grade' => $this->pick('grade_level', $d['grade'] ?? null, $p->d->grade, 'grade level'), 'rank' => $this->pick('staff_rank', $d['rank'] ?? null, $p->d->rank, 'rank')]
            + ['first_appointed' => $first, 'confirmed_on' => $d['confirmed_on'] ?? null, 'promoted_on' => $d['promoted_on'] ?? null]);
        DB::table('people')->where('id', $p->id)->update(['official' => trim($d['official'] ?? '') ?: null, 'updated_at' => now()]);
        $first && DB::table('appointments')->where('id', $p->appointment_id)->whereNull('appointed')->update(['appointed' => $first]);
        // PTA and volunteer staff are counted under their own category in the registry.
        if ($employer && (int) $employer !== (int) $p->d->employer) {
            $own = DB::table('catalog')->where(['type' => 'category', 'active' => 1, 'name' => DB::table('catalog')->where('id', $employer)->value('name')])->first();
            $this->placed($p, ['category' => $own->id ?? $this->e->ref('category', $p->teaches ? 'category-permanent-teaching' : 'category-permanent-non-teaching')->id]);
        }
    }

    private function work(Request $r, object $p, bool $own): void
    {
        $d = $r->validate(['designation' => 'nullable|integer', 'subjects' => 'nullable|array|max:40', 'subjects.*' => 'integer|distinct', 'work' => 'nullable|integer']);
        $change = [];
        if (! $own && ! $p->office && ! empty($d['work'])) {
            $change['work'] = $this->pick('work', $d['work'], $p->work, 'category of staff');
        }
        $teaches = (bool) DB::table('catalog')->where('id', $change['work'] ?? $p->work)->value('eligible');
        if (! empty($d['designation']) && ! ($own && $p->d->checked_at)) {
            $change['designation'] = $this->pick($p->office ? 'office_designation' : 'designation', $d['designation'], $p->designation, 'designation');
            $this->e->check(! $own || $change['designation'] === (int) $p->designation || ! self::reserved(DB::table('catalog')->find($change['designation']), $p), $p->office ? 'The office names the head of a department.' : 'The school makes somebody head teacher.');
        }
        $subjects = $teaches ? array_map('intval', $d['subjects'] ?? []) : [];
        $this->e->check(! array_diff($subjects, StaffLists::of('subject', $p->subjects->pluck('id')->all())->pluck('id')->map(fn ($v) => (int) $v)->all()), 'Choose the subjects from the list.');
        $this->choose($p, 'subject', $subjects);
        $this->placed($p, $change);
        if (isset($change['work']) && (int) $change['work'] !== (int) $p->work) {
            StaffLogin::belong((int) $p->id, (int) $p->unit_id);
        }
    }

    /** Changes the current appointment and keeps the one before. Filling in what was still empty is not a change. */
    private function placed(object $p, array $change): void
    {
        $now = DB::table('appointments')->where('id', $p->appointment_id)->lockForUpdate()->first();
        $change = array_filter($change, fn ($v, $k) => $v && (int) $v !== (int) $now?->$k, ARRAY_FILTER_USE_BOTH);
        if (! $now || ! $change) {
            return;
        }
        $snapshot = json_decode($now->snapshot, true) ?: [];
        foreach ($change as $k => $id) {
            $row = DB::table('catalog')->find($id);
            $snapshot[$k] = $row->name;
            if ($k === 'category') {
                $snapshot['parents'] = [];
                while ($row->parent_id) {
                    $row = DB::table('catalog')->find($row->parent_id);
                    $snapshot['parents'][] = $row->name;
                }
                $change['group_id'] = $row->id;
            }
        }
        if (array_keys($change) === ['designation'] && $now->designation === null) {
            DB::table('appointments')->where('id', $now->id)->update($change + ['snapshot' => json_encode($snapshot)]);

            return;
        }
        $new = array_diff_key((array) $now, array_flip(['id', 'person_id', 'unit_id', 'officer', 'current', 'ends', 'created_at', 'updated_at']));
        $this->e->history('appointments', $p->id, $p->unit_id, $change + ['snapshot' => json_encode($snapshot), 'starts' => max(today()->toDateString(), $now->starts), 'reason' => 'Changed on the staff record'] + $new);
    }
}
