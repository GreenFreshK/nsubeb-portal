<?php

namespace App\Console\Commands;

use App\Education;
use App\Http\EducationAdmin;
use App\Models\User;
use App\Registry;
use App\Seeding\AcademicStandards;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Nasarawa sample data (brief section 45, revised in Phase 4A). Idempotent and written through the portal's own
 * services. Real Nasarawa LGEAs and school names (each "To be confirmed by NSUBEB"); every person is synthetic and
 * tagged extra.sample = true. Earlier DEMO-* and DEV-* fixtures are retired (inactive), never deleted.
 * Expected counts: docs/SAMPLE_DATA_EXPECTED.md.
 */
class DemoSeed extends Command
{
    protected $signature = 'nsubeb:demo-seed {--learning : Also make the marks and e-learning samples (always done outside tests)}';

    protected $description = 'Create or complete the Nasarawa sample data (@demo.nsubeb.invalid accounts, sample-tagged people)';

    const DOMAIN = '@demo.nsubeb.invalid';

    const HQ = 'HQ';

    // LGA code => headquarters town. Unit code is LGEA-<LGA code>, name "<LGA> LGEA".
    const LGEAS = ['akwanga' => 'Akwanga', 'awe' => 'Awe', 'doma' => 'Doma', 'karu' => 'New Karu', 'keana' => 'Keana', 'keffi' => 'Keffi', 'kokona' => 'Garaku',
        'lafia' => 'Lafia', 'nasarawa' => 'Nasarawa', 'nasarawa-eggon' => 'Eggon', 'obi' => 'Obi', 'toto' => 'Toto', 'wamba' => 'Wamba'];

    // Provisional code => [name, LGA code, school type, [female, male, withdrawn] learners, [teaching, non-teaching] extra staff]
    const SCHOOLS = [
        'NS-AKW-001' => ['Akwanga Pilot Primary School', 'akwanga', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-KEF-001' => ['Kofar Hausa Primary School', 'keffi', 'primary-eccde', [8, 8, 1], [1, 1]],
        'NS-KEF-002' => ['Yelwa Primary School', 'keffi', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-KEF-003' => ['Ibrahim Barde Nursery and Primary School', 'keffi', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-LAF-001' => ['Lafia East Pilot Primary School', 'lafia', 'primary-eccde', [8, 8, 1], [1, 1]],
        'NS-LAF-002' => ['LGEA Primary School Ombi Anzaku', 'lafia', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-LAF-003' => ["TA'AL Modern Nursery and Primary School", 'lafia', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-KRU-001' => ['Central Pilot Primary School, New Karu', 'karu', 'primary-eccde', [12, 12, 1], [2, 1]],
        'NS-KRU-002' => ['LEA Primary School Nyanya-Gwandara', 'karu', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-KRU-003' => ['Government Junior Secondary School Koroduma', 'karu', 'junior-secondary', [8, 8, 1], [1, 1]],
        'NS-DOM-001' => ['LGEA Primary School Alwaza', 'doma', 'primary-eccde', [5, 5, 0], [2, 0]],
        'NS-DOM-002' => ['Government Junior Secondary School Owaza', 'doma', 'junior-secondary', [5, 5, 0], [2, 0]],
        'NS-NAS-001' => ['LGEA Primary School Amaku', 'nasarawa', 'primary-eccde', [5, 5, 0], [2, 0]],
    ];

    const SOURCE = 'School name from public listings of Nasarawa State basic schools. Code is provisional. To be confirmed by NSUBEB.';

    // Roles created as data when missing, with their permission codes. Permissions are added to existing roles.
    const ROLES = [
        'emis-officer' => ['EMIS Officer', ['directory-read', 'school.view', 'staff.view', 'learner.view', 'learner.create', 'learner.enrol', 'staff.onboard', 'arms.manage', 'zones.manage', 'registry.report', 'registry.export', 'reports.manage', 'references.manage', 'results.manage', 'scheme.manage',
            'attendance.view', 'results.view', 'lesson.view', 'inspection.view', 'intelligence.view', 'intelligence.manage', 'reports.export', 'calendar.manage', 'subjects.manage', 'grading.manage', 'formats.manage']],
        'academic-standards-officer' => ['Academic Standards Officer', ['directory-read', 'school.view', 'staff.view', 'learner.view', 'references.manage', 'calendar.manage', 'subjects.manage', 'grading.manage', 'formats.manage', 'results.view', 'reports.export', 'content.review']],
        'lgea-monitoring-officer' => ['LGEA Monitoring Officer', ['directory-read', 'school.view', 'staff.view', 'learner.view', 'registry.report', 'attendance.view', 'results.view', 'lesson.view', 'inspection.view', 'intelligence.view']],
        'ict-staff' => ['ICT Staff', ['directory-read', 'school.view', 'staff.view', 'learner.view', 'learner.create', 'learner.edit', 'learner.enrol', 'staff.onboard', 'registry.import', 'registry.export', 'cards.view', 'cards.issue', 'attendance.view']],
        'examination-officer' => ['Examination Officer', ['directory-read', 'learner.view', 'results.view', 'results.enter', 'cbt.manage', 'classes.all', 'attendance.view']],
    ];

    // login => [display name, unit code, roles, staff designation code or null for office users, gender]
    const ACCOUNTS = [
        'hq.admin' => ['Hadiza Musa Danladi', self::HQ, ['subeb-administrator'], null, 'gender-female'],
        'hq.emis' => ['Ishaku Peter Agbo', self::HQ, ['emis-officer'], null, 'gender-male'],
        'hq.officer2' => ['Rakiya Yusuf Tanko', self::HQ, ['academic-standards-officer'], null, 'gender-female'],
        'lafia.admin' => ['Abdullahi Sani Ogah', 'LGEA-LAFIA', ['lgea-administrator'], null, 'gender-male'],
        'keffi.admin' => ['Grace Ayuba Iliya', 'LGEA-KEFFI', ['lgea-administrator'], null, 'gender-female'],
        'karu.admin' => ['Daniel Bala Akwe', 'LGEA-KARU', ['lgea-administrator'], null, 'gender-male'],
        'cpk.head' => ['Esther Danjuma Onah', 'NS-KRU-001', ['head-teacher', 'school-administrator'], 'designation-head-teacher', 'gender-female'],
        'cpk.teacher' => ['Yakubu Haruna Adamu', 'NS-KRU-001', ['teacher'], 'designation-class-teacher', 'gender-male'],
        'lep.head' => ['Usman Aliyu Garba', 'NS-LAF-001', ['head-teacher', 'school-administrator'], 'designation-head-teacher', 'gender-male'],
        'lep.teacher' => ['Ladi Samuel Odeh', 'NS-LAF-001', ['teacher'], 'designation-class-teacher', 'gender-female'],
        'khp.head' => ['Halima Shehu Bello', 'NS-KEF-001', ['head-teacher', 'school-administrator'], 'designation-head-teacher', 'gender-female'],
        'khp.teacher' => ['Iliya Gambo Zakari', 'NS-KEF-001', ['teacher'], 'designation-class-teacher', 'gender-male'],
        'gjk.head' => ['Emmanuel Tanko Egba', 'NS-KRU-003', ['head-teacher', 'school-administrator'], 'designation-head-teacher', 'gender-male'],
        'gjk.teacher' => ['Amina Ibrahim Audu', 'NS-KRU-003', ['teacher'], 'designation-class-teacher', 'gender-female'],
        // The school's EMIS (ICT) officer registers arms and admits learners.
        'cpk.emis' => ['Sunday Audu Maikano', 'NS-KRU-001', ['emis-officer'], null, 'gender-male'],
        'lep.emis' => ['Maryam Idris Alkali', 'NS-LAF-001', ['emis-officer'], null, 'gender-female'],
        'khp.emis' => ['Joseph Danladi Anzaku', 'NS-KEF-001', ['emis-officer'], null, 'gender-male'],
        // The EMIS officer of a local government adds its zones.
        'lafia.emis' => ['Blessing Audu Ogiri', 'LGEA-LAFIA', ['emis-officer'], null, 'gender-female'],
        'gjk.emis' => ['Rahila Yakubu Bako', 'NS-KRU-003', ['emis-officer'], null, 'gender-female'],
        // The KEMIS customer service team.
        'kemis.lead' => ['Ruth Bala Gyang', self::HQ, ['kemis-support-lead'], null, 'gender-female'],
        'kemis.agent' => ['Tunde Peter Ogah', self::HQ, ['kemis-support'], null, 'gender-male'],
    ];

    // Three learner accounts at Central Pilot: [login, first name, surname, gender, birth]
    const LEARNERS = [['cpk.learner1', 'Zainab', 'Abubakar', 'gender-female', '2017-03-14'], ['cpk.learner2', 'Samuel', 'Ajeh', 'gender-male', '2017-07-02'], ['cpk.learner3', 'Fatima', 'Haruna', 'gender-female', '2016-11-21']];

    // Synthetic name parts. Combinations are generated; they are not the names of real people.
    const FEMALE = ['Aisha', 'Amina', 'Hauwa', 'Zainab', 'Fatima', 'Halima', 'Rakiya', 'Hadiza', 'Blessing', 'Grace', 'Mercy', 'Esther', 'Joy', 'Ngozi', 'Chioma', 'Adaeze', 'Folake', 'Yetunde', 'Ladi', 'Asabe', 'Lami', 'Naomi', 'Rahila', 'Saratu'];

    const MALE = ['Musa', 'Ibrahim', 'Abdullahi', 'Usman', 'Sani', 'Yakubu', 'Danjuma', 'Emmanuel', 'Daniel', 'Samuel', 'Peter', 'John', 'Chinedu', 'Emeka', 'Tunde', 'Segun', 'Bala', 'Haruna', 'Ishaku', 'Ayuba', 'Iliya', 'Gambo', 'Shehu', 'Aliyu'];

    const SURNAMES = ['Adamu', 'Abubakar', 'Bello', 'Garba', 'Audu', 'Danladi', 'Tanko', 'Zakari', 'Haruna', 'Yusuf', 'Ogah', 'Agbo', 'Onah', 'Akwe', 'Obande', 'Eze', 'Okafor', 'Adebayo', 'Ogunleye', 'Gyang', 'Iliya', 'Ayuba', 'Aku', 'Ajeh', 'Egba', 'Odeh', 'Umaru', 'Idris', 'Jibrin', 'Alhassan'];

    public static function guardEnvironment(): ?string
    {
        $db = DB::selectOne('select database() as db, @@port as port, @@datadir as dir');
        $env = app()->environment();
        if (! in_array($db->db, ['nsubebdev', 'nsubebtest'], true) || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            return "Refusing: database {$db->db} is not nsubebdev or nsubebtest on the dedicated server.";
        }
        // Tests run with APP_ENV=testing and may seed only nsubebtest.
        if (! ($env === 'local' || ($env === 'testing' && $db->db === 'nsubebtest'))) {
            return "Refusing: APP_ENV is $env.";
        }

        return null;
    }

    /** Current sample logins (nsubeb:demo-passwords sets passwords for these only). */
    public static function logins(): array
    {
        return array_map(fn ($l) => $l.self::DOMAIN, array_merge(array_keys(self::ACCOUNTS), array_column(self::LEARNERS, 0), \App\Seeding\LearningSeed::logins()));
    }

    public function handle(): int
    {
        if ($why = self::guardEnvironment()) {
            $this->error($why);

            return 1;
        }
        if (! app()->environment('testing') && self::realSchools()) {
            $this->error('Refusing: the real schools are loaded and the sample schools are closed (21 December 2026). Use nsubeb:demo-fill --real for sample learners in the real schools.');

            return 1;
        }
        $platform = User::where('active', 1)->whereIn('id', DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')
            ->where('r.code', 'platform-super-administrator')->whereNull('a.revoked_at')->select('a.user_id'))->orderBy('id')->first();
        if (! $platform) {
            $this->error('Refusing: no active platform administrator exists to authorise access grants.');

            return 1;
        }
        if (! DB::table('units')->where(['code' => self::HQ, 'kind' => 'hq'])->exists()) {
            $this->error('Refusing: the HQ unit (code HQ) is missing. Run php artisan db:seed --force first.');

            return 1;
        }
        $retired = [];
        DB::transaction(function () use ($platform, &$retired) {
            $retired = $this->seed($platform);
        });
        $this->table(['Sample record', 'Count'], collect(self::counts())->map(fn ($v, $k) => [$k, $v])->values()->all());
        if (! app()->environment('testing') || $this->option('learning')) {
            $this->table(['Marks and e-learning sample', 'Count'], collect(\App\Seeding\LearningSeed::counts() + ['library_books' => \App\Seeding\LibrarySeed::count(), 'shared_notes' => \App\Seeding\NoteSeed::count(), 'support_chats' => \App\Seeding\SupportSeed::count(), 'management_staff' => \App\Seeding\OfficeSeed::count()])->map(fn ($v, $k) => [$k, $v])->values()->all());
        }
        $this->line('Retired in this run: '.json_encode($retired));

        return 0;
    }

    /** The NSUBEB list of schools is loaded (nsubeb:school-list). */
    public static function realSchools(): bool
    {
        return DB::table('school_profiles')->where('extra', 'like', '%"list":%')->exists();
    }

    public static function counts(): array
    {
        $users = DB::table('users')->whereIn('email', self::logins())->pluck('id');
        $people = DB::table('people')->where('extra', 'like', '%"sample":true%')->whereNull('archived_at')->pluck('id');
        $units = DB::table('units')->where('active', 1)->where(fn ($q) => $q->where('code', 'like', 'LGEA-%')->orWhere('code', 'like', 'NS-%'))->pluck('id');

        return ['lgeas' => DB::table('units')->whereIn('id', $units)->where('kind', 'lgea')->count(), 'schools' => DB::table('units')->whereIn('id', $units)->where('kind', 'school')->count(),
            'users' => $users->count(), 'active_users' => DB::table('users')->whereIn('id', $users)->where('active', 1)->count(),
            'assignments' => DB::table('assignments')->whereIn('user_id', $users)->whereIn('unit_id', $units->push(DB::table('units')->where('code', self::HQ)->value('id')))->whereNull('revoked_at')->count(),
            'people' => $people->count(), 'learners' => DB::table('people')->whereIn('id', $people)->where('kind', 'learner')->count(), 'staff' => DB::table('people')->whereIn('id', $people)->where('kind', 'staff')->count(),
            'open_enrolments' => DB::table('enrolments')->whereIn('person_id', $people)->where('current', 1)->whereNull('closed_on')->count(),
            'postings' => DB::table('postings')->whereIn('person_id', $people)->where('current', 1)->count(), 'placements' => DB::table('placements')->whereIn('person_id', $people)->where('current', 1)->count(),
            'retired_units' => DB::table('units')->where('active', 0)->where(fn ($q) => $q->where('code', 'like', 'DEMO-%')->orWhere('code', 'like', 'DEV-%'))->count()];
    }

    private function as(User $u): void
    {
        auth()->setUser($u->fresh());
        app(Education::class)->beginChunk();
    }

    private function seed(User $platform): array
    {
        $e = app(Education::class);
        $registry = app(Registry::class);
        $this->as($platform);
        foreach (self::ROLES as $code => [$name, $rights]) {
            if (! DB::table('roles')->where('code', $code)->exists()) {
                DB::table('roles')->insert(['code' => $code, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                Registry::audit('role.created', ['code' => $code, 'sample' => true]);
            }
            $role = DB::table('roles')->where('code', $code)->value('id');
            foreach (DB::table('permissions')->whereIn('code', $rights)->pluck('id') as $permission) {
                if (! DB::table('permission_role')->where(['role_id' => $role, 'permission_id' => $permission])->exists()) {
                    $registry->access($platform, ['role_id' => $role, 'permission_id' => $permission, 'operation' => 'grant']);
                }
            }
        }
        // Accounts. Nobody can sign in until nsubeb:demo-passwords sets known passwords.
        $users = [];
        foreach (self::ACCOUNTS as $login => [$name]) {
            $user = User::where('email', $login.self::DOMAIN)->first() ?? tap(new User, function ($u) use ($login, $name) {
                $u->name = $name;
                $u->email = $login.self::DOMAIN;
                $u->password = Str::random(64);
                $u->active = true;
                $u->save();
            });
            if ($user->name !== $name || ! $user->active) {
                $user->forceFill(['name' => $name, 'active' => true])->save();
            }
            $users[$login] = $user;
        }
        $grant = function (string $login, string $role, string $unit) use ($platform, $registry, $users) {
            $key = ['user_id' => $users[$login]->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'unit_id' => DB::table('units')->where('code', $unit)->value('id')];
            if (! DB::table('assignments')->where($key)->whereNull('revoked_at')->exists()) {
                $this->as($platform);
                $registry->access($platform, $key + ['operation' => 'grant']);
            }
        };
        $grant('hq.admin', 'subeb-administrator', self::HQ);
        $hq = $users['hq.admin']->fresh();
        foreach (['hq.emis', 'hq.officer2'] as $login) {
            foreach (self::ACCOUNTS[$login][2] as $role) {
                $grant($login, $role, self::HQ);
            }
        }
        // Retire the earlier fixtures first so the old Demo State calendar and units do not interfere.
        $retired = $this->retire($platform);
        // Academic standards and the calendar: drafted by hq.officer2, published by hq.admin.
        $standards = new AcademicStandards($users['hq.officer2']->fresh(), $hq, fn (User $u) => $this->as($u));
        $standards->run();
        $this->as($hq);
        $root = DB::table('units')->where('code', self::HQ)->value('id');
        foreach (self::LGEAS as $lga => $town) {
            $code = 'LGEA-'.strtoupper($lga);
            $name = DB::table('lgas')->where('code', $lga)->value('name').' LGEA';
            if (! DB::table('units')->where('code', $code)->exists()) {
                $this->as($hq);
                $registry->create($hq, ['code' => $code, 'name' => $name, 'kind' => 'lgea', 'parent_id' => $root, 'lga_id' => DB::table('lgas')->where('code', $lga)->value('id')]);
            }
            $unit = DB::table('units')->where('code', $code)->first();
            if ($unit->responsibility !== "Headquarters: $town") {
                DB::table('units')->where('id', $unit->id)->update(['responsibility' => "Headquarters: $town"]);
                Registry::audit('unit.settings', ['id' => $unit->id, 'responsibility' => "Headquarters: $town", 'sample' => true]);
            }
        }
        foreach (self::SCHOOLS as $code => [$name, $lga, $type]) {
            if (! DB::table('units')->where('code', $code)->exists()) {
                $this->as($hq);
                $registry->create($hq, ['code' => $code, 'name' => $name, 'kind' => 'school', 'parent_id' => DB::table('units')->where('code', 'LGEA-'.strtoupper($lga))->value('id'),
                    'lga_id' => DB::table('lgas')->where('code', $lga)->value('id'), 'classification_id' => DB::table('classifications')->where('code', $type)->value('id')]);
            }
            $unit = (int) DB::table('units')->where('code', $code)->value('id');
            $levels = DB::table('classification_levels as m')->join('classifications as c', 'c.id', 'm.classification_id')->where('c.code', $type)->pluck('m.education')->sort()->values()->all();
            $profile = DB::table('school_profiles')->where('unit_id', $unit)->first();
            $have = DB::table('school_levels')->where('unit_id', $unit)->pluck('education')->sort()->values()->all();
            if (! $profile || $have != $levels || $profile->address !== 'To be confirmed by NSUBEB') {
                $this->as($hq);
                app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'profile', 'classification_id' => DB::table('classifications')->where('code', $type)->value('id'),
                    'levels' => $levels, 'operation' => 'operation-open', 'ownership' => 'ownership-public', 'address' => 'To be confirmed by NSUBEB']), 'school', $unit);
            }
            $extra = json_decode(DB::table('school_profiles')->where('unit_id', $unit)->value('extra') ?? '{}', true) ?: [];
            if (($extra['verification'] ?? null) !== 'To be confirmed by NSUBEB') {
                DB::table('school_profiles')->where('unit_id', $unit)->update(['extra' => json_encode($extra + ['verification' => 'To be confirmed by NSUBEB', 'source' => self::SOURCE, 'provisional_code' => true])]);
            }
        }
        $standards->removeOtherTypes();
        foreach (array_slice(self::ACCOUNTS, 3, null, true) as $login => [, $unit, $roles]) {
            foreach ($roles as $role) {
                $grant($login, $role, $unit);
            }
        }
        if (! DB::table('catalog')->where('code', 'designation-school-clerk')->exists()) {
            $this->as($hq);
            $e->configure(Request::create('/', 'POST', ['type' => 'designation', 'code' => 'designation-school-clerk', 'name' => 'School Clerk', 'position' => 20, 'active' => 1]));
        }
        // Staff with logins.
        foreach (self::ACCOUNTS as $login => [$name, $unit, , $designation, $gender]) {
            if (! $designation) {
                continue;
            }
            $official = 'NS-'.strtoupper(str_replace('.', '-', $login));
            $person = DB::table('people')->where('official', $official)->first();
            if (! $person) {
                $this->as($hq);
                $parts = explode(' ', $name);
                $id = $e->register('staff', DB::table('units')->where('code', $unit)->value('id'), ['first_name' => $parts[0], 'middle_name' => $parts[1], 'surname' => $parts[2], 'gender' => $gender,
                    'birth' => '1984-04-10', 'starts' => '2025-09-01', 'appointed' => '2025-08-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching',
                    'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => $designation, 'official' => $official]);
                $person = DB::table('people')->find($id);
            }
            $this->tag($person, $users[$login]);
        }
        $class = $this->centralPilotClass($hq);
        $cpk = (int) DB::table('units')->where('code', 'NS-KRU-001')->value('id');
        foreach (self::LEARNERS as $i => [$login, $first, $surname, $gender, $birth]) {
            $admission = 'NS-KRU-001-L'.($i + 1);
            $person = DB::table('people as p')->join('enrolments as en', 'en.person_id', 'p.id')->where(['en.unit_id' => $cpk, 'en.admission' => $admission])->select('p.*')->first();
            if (! $person) {
                $this->as($hq);
                $id = $e->register('learner', $cpk, ['first_name' => $first, 'surname' => $surname, 'gender' => $gender, 'birth' => $birth, 'starts' => '2026-09-14', 'admission' => $admission, 'enrolment' => 'enrolment-enrolled', 'class_id' => $class]);
                $person = DB::table('people')->find($id);
            }
            // The portal made the account; these three also have a known address, for the tests and nsubeb:demo-passwords.
            $user = User::where('email', $login.self::DOMAIN)->first();
            if (! $person->user_id) {
                DB::table('people')->where('id', $person->id)->update(['user_id' => $user->id]);
                $person->user_id = $user->id;
            }
            $user ??= tap(User::findOrFail($person->user_id), fn ($u) => $u->forceFill(['email' => $login.self::DOMAIN])->save());
            $user->active || $user->forceFill(['active' => true])->save();
            $this->tag($person, $user);
        }
        $this->people($hq, $class);
        $this->as($platform);
        \App\LearnerLogin::backfill();
        \App\StaffLogin::backfill();
        StaffLogins::sample();
        $this->classSetup($hq, $class);
        $this->lastSession($hq);
        $this->zones();
        $this->branding($hq->fresh());
        // Tests that do not need the e-learning samples leave them out, which saves minutes over the whole suite.
        if (! app()->environment('testing') || $this->option('learning')) {
            (new \App\Seeding\LearningSeed($hq->fresh(), fn (User $u) => $this->as($u)))->run();
            (new \App\Seeding\LibrarySeed($hq->fresh(), fn (User $u) => $this->as($u)))->run();
            (new \App\Seeding\SupportSeed)->run(self::DOMAIN);
            (new \App\Seeding\NoteSeed(fn (User $u) => $this->as($u)))->run();
            (new \App\Seeding\OfficeSeed(fn (User $u) => $this->as($u), $hq->fresh()))->run();
            StaffLogins::sample();
        }
        auth()->forgetUser();

        return $retired;
    }

    /** Sets DEMO-* and DEV-* units, every unit below them, their legacy sample users and fixtures inactive. Nothing is deleted. */
    private function retire(User $platform): array
    {
        $this->as($platform);
        $ids = DB::table('units')->where(fn ($q) => $q->where('code', 'like', 'DEMO-%')->orWhere('code', 'like', 'DEV-%'))->pluck('id')->all();
        for ($frontier = $ids; $frontier;) {
            $frontier = DB::table('units')->whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = array_merge($ids, $frontier);
        }
        $units = DB::table('units')->whereIn('id', $ids)->where('active', 1)->get();
        foreach ($units as $u) {
            DB::table('units')->where('id', $u->id)->update(['active' => 0, 'updated_at' => now()]);
            DB::table('unit_history')->insert(['unit_id' => $u->id, 'parent_id' => $u->parent_id, 'name' => $u->name, 'officer' => $platform->id, 'effective' => now(), 'reason' => 'Retired fixture (Phase 4A Nasarawa sample data)', 'details' => json_encode(['event' => 'retired', 'active' => 0])]);
        }
        // Users whose every live assignment is at a retired unit, other than the current sample accounts.
        $keep = DB::table('users')->whereIn('email', self::logins())->pluck('id');
        $users = DB::table('users')->where('active', 1)->whereNotIn('id', $keep)->whereIn('id', DB::table('assignments')->whereIn('unit_id', $ids)->whereNull('revoked_at')->select('user_id'))
            ->whereNotIn('id', DB::table('assignments')->whereNotIn('unit_id', $ids)->whereNull('revoked_at')->select('user_id'))->pluck('id');
        DB::table('users')->whereIn('id', $users)->update(['active' => 0, 'updated_at' => now()]);
        if ($units->isNotEmpty() || $users->isNotEmpty()) {
            Registry::audit('fixtures.retired', ['units' => $units->pluck('code'), 'users' => $users]);
        }

        return ['units' => $units->count(), 'users' => $users->count()];
    }

    private function name(int $n, string $gender): array
    {
        $given = $gender === 'gender-female' ? self::FEMALE : self::MALE;

        return [$given[$n % count($given)], self::SURNAMES[($n * 7 + 3) % count(self::SURNAMES)]];
    }

    /** Extra synthetic learners and staff per school. */
    private function people(User $hq, int $class): void
    {
        $e = app(Education::class);
        $n = 0;
        foreach (self::SCHOOLS as $code => [, , , [$female, $male, $withdrawn], [$teaching, $clerks]]) {
            $unit = (int) DB::table('units')->where('code', $code)->value('id');
            $start = $code === 'NS-KRU-001' ? count(self::LEARNERS) + 1 : 1;
            $mixed = [];
            for ($f = 0, $m = 0; $f < $female || $m < $male;) {
                if ($f < $female) { $mixed[] = 'gender-female'; $f++; }
                if ($m < $male) { $mixed[] = 'gender-male'; $m++; }
            }
            $junior = DB::table('units as u')->join('classifications as c', 'c.id', 'u.classification_id')->where('u.id', $unit)->value('c.code') === 'junior-secondary';
            foreach ($mixed as $i => $gender) {
                $n++;
                $admission = $code.'-L'.($start + $i);
                if (DB::table('enrolments')->where(['unit_id' => $unit, 'admission' => $admission])->exists()) {
                    continue;
                }
                [$first, $surname] = $this->name($n, $gender);
                $out = $i >= count($mixed) - $withdrawn;
                $this->as($hq);
                $id = $e->register('learner', $unit, ['first_name' => $first, 'surname' => $surname, 'gender' => $gender, 'birth' => sprintf($junior ? '2013-%02d-%02d' : '2017-%02d-%02d', ($i % 12) + 1, ($i % 27) + 1),
                    'starts' => '2026-09-14', 'admission' => $admission, 'enrolment' => $out ? 'enrolment-withdrawn' : 'enrolment-enrolled'] + ($code === 'NS-KRU-001' && $i < 9 ? ['class_id' => $class] : []));
                $this->tagOnly($id);
            }
            for ($i = 0; $i < $teaching + $clerks; $i++) {
                $official = $code.'-S'.str_pad($i + 1, 2, '0', STR_PAD_LEFT);
                if (DB::table('people')->where('official', $official)->exists()) {
                    continue;
                }
                $n++;
                $gender = $i % 2 ? 'gender-female' : 'gender-male';
                [$first, $surname] = $this->name($n + 11, $gender);
                $clerk = $i >= $teaching;
                $this->as($hq);
                $id = $e->register('staff', $unit, ['first_name' => $first, 'surname' => $surname, 'gender' => $gender, 'birth' => sprintf('19%02d-06-%02d', 78 + $i, $i + 3), 'starts' => '2025-09-01', 'appointed' => '2025-08-01',
                    'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching', 'employment' => 'employment-active',
                    'work' => $clerk ? 'work-non-teaching' : 'work-teaching', 'designation' => $clerk ? 'designation-school-clerk' : 'designation-class-teacher', 'official' => $official]);
                $this->tagOnly($id);
            }
        }
    }

    /**
     * Learners of Lafia East who were in class in 2025/2026, so promotion can be tried: Primary 1A, 1B, 2A and 6 still
     * need decisions, Primary 3 has them (promoted, repeating and one dropout).
     */
    private function lastSession(User $hq): void
    {
        $unit = (int) DB::table('units')->where('code', 'NS-LAF-001')->value('id');
        if (DB::table('enrolments')->where(['unit_id' => $unit, 'admission' => 'NS-LAF-001-P1'])->exists()) {
            return;
        }
        $e = app(Education::class);
        $session = DB::table('catalog')->where(['type' => 'session', 'code' => '2025-2026'])->first();
        $orphans = DB::table('catalog')->where('type', 'orphan')->pluck('id', 'code');
        $arm = function (string $level, string $arm) use ($unit) {
            $key = ['unit_id' => $unit, 'level' => DB::table('catalog')->where('code', $level)->value('id'), 'arm' => $arm];
            DB::table('school_arms')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);

            return DB::table('school_arms')->where($key)->first();
        };
        // The session is closed, so it is opened for the sample learners inside this transaction only.
        DB::table('catalog')->where('id', $session->id)->update(['status' => 'open']);
        $n = 0;
        foreach ([['level-primary-1', 'A', 6, 2019], ['level-primary-1', 'B', 6, 2019], ['level-primary-2', 'A', 8, 2018], ['level-primary-3', null, 10, 2017], ['level-primary-6', null, 10, 2014]] as [$code, $letter, $count, $born]) {
            $level = DB::table('catalog')->where('code', $code)->first();
            $this->as($hq);
            $class = \App\ClassArms::group($unit, $level, $letter ? $arm($code, $letter) : null, (int) $session->id, true);
            $ids = [];
            for ($i = 0; $i < $count; $i++) {
                $n++;
                $gender = $n % 2 ? 'gender-female' : 'gender-male';
                [$first, $surname] = $this->name($n + 5, $gender);
                $this->as($hq);
                $ids[] = $id = $e->register('learner', $unit, ['first_name' => $first, 'surname' => $surname, 'gender' => $gender, 'birth' => sprintf('%d-%02d-%02d', $born + [0, 0, 1, 0, -1, 0, 0, 1, -2, 0][$i % 10], ($n * 5) % 12 + 1, ($n * 7) % 27 + 1),
                    'starts' => '2025-09-15', 'admission' => "NS-LAF-001-P$n", 'enrolment' => 'enrolment-enrolled', 'class_id' => $class->id]);
                DB::table('people')->where('id', $id)->update(['orphan' => $orphans['orphan-'.(['both-parents-alive', 'both-parents-alive', 'both-parents-alive', 'father-died', 'both-parents-alive', 'both-parents-alive', 'mother-died', 'both-parents-alive', 'both-parents-alive', 'both-parents-alive', 'both-parents-died'][$n % 11])]]);
                $this->tagOnly($id);
            }
            if ($code === 'level-primary-3') {
                $decided = [$class->id, $ids];
            }
        }
        $arm('level-primary-2', 'B');
        DB::table('catalog')->where('id', $session->id)->update(['status' => $session->status]);
        $promotion = app(\App\Promotion::class);
        $this->as($hq);
        [$class, $ids] = $decided;
        $promotion->decide($unit, 'repeated', ['class' => $class, 'people' => array_slice($ids, 0, 2), 'reason' => DB::table('catalog')->where('code', 'repeat_reason-low-results')->value('id')]);
        $promotion->decide($unit, 'dropout', ['class' => $class, 'people' => [$ids[2]], 'reason' => DB::table('catalog')->where('code', 'dropout_reason-financial-hardship')->value('id')]);
        $promotion->decide($unit, 'promoted', ['class' => $class, 'people' => array_slice($ids, 3)]);
    }

    /**
     * The official wards of every local government, and once a ward for every sample school: one school in each ward as
     * far as they go. Where the sample schools stand is made up. What an office changes or deletes stays as it is.
     */
    private function zones(): void
    {
        foreach (DB::table('units as u')->join('lgas as l', 'l.id', 'u.lga_id')->where(['u.kind' => 'lgea', 'u.active' => 1])->where('u.code', 'like', 'LGEA-%')->orderBy('u.code')->get(['u.id', 'u.code', 'l.name']) as $lgea) {
            $done = fn (string $action) => DB::table('audit_events')->where('action', $action)->where('details', 'like', '%"lgea":'.$lgea->id.',%')->exists();
            $done('zone.created') || \App\Zones::fill((int) $lgea->id, $lgea->code);
            $wards = DB::table('zones')->where('unit_id', $lgea->id)->orderBy('id')->get(['id', 'name']);
            if ($wards->isEmpty() || $done('zone.sample')) {
                continue;
            }
            // Filled-in sample schools first (primary, then junior secondary), then the others; filled-in ones carry the ward's name.
            $schools = DB::table('units')->where(['parent_id' => $lgea->id, 'kind' => 'school', 'active' => 1])->orderByRaw("code not like 'SMP-%', case when code like 'SMP-%' then right(code, 1) end desc, code")->get(['id', 'code', 'name']);
            foreach ($schools as $i => $s) {
                $ward = $wards[$i % $wards->count()];
                $kind = str_ends_with($s->code, 'J') ? 'Junior Secondary School' : 'Primary School';
                DB::table('units')->where('id', $s->id)->update(['zone_id' => $ward->id, 'updated_at' => now()] + (str_starts_with($s->code, 'SMP-') ? ['name' => \App\Zones::sampleName($lgea->name, $ward->name, $kind)] : []));
            }
            Registry::audit('zone.sample', ['lgea' => (int) $lgea->id, 'schools' => $schools->count()]);
        }
    }

    /** Primary 4A at Central Pilot, in the session headquarters has made current (2026/2027 on a first run): lets score entry and the term-close refusal be shown in the browser. */
    private function centralPilotClass(User $hq): int
    {
        $unit = (int) DB::table('units')->where('code', 'NS-KRU-001')->value('id');
        $now = \App\AcademicCalendar::current('session');
        $session = $now->id;
        $level = DB::table('catalog')->where(['type' => 'level', 'code' => 'level-primary-4'])->value('id');
        $id = DB::table('class_groups')->where(['unit_id' => $unit, 'session' => $session, 'level' => $level, 'name' => 'Primary 4A'])->value('id');
        if (! $id) {
            $this->as($hq);
            app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'class', 'name' => 'Primary 4A', 'session' => $now->code, 'level' => 'level-primary-4']), 'school', $unit);
            $id = DB::table('class_groups')->where(['unit_id' => $unit, 'session' => $session, 'level' => $level, 'name' => 'Primary 4A'])->value('id');
        }

        return (int) $id;
    }

    /** Primary 4 subjects from the published curriculum (first option of each choice group), and the class teacher. */
    private function classSetup(User $hq, int $class): void
    {
        $unit = (int) DB::table('class_groups')->where('id', $class)->value('unit_id');
        $body = json_decode(\App\Standards::published('curriculum', 'nerdc-2025')->body, true);
        $teacher = DB::table('people')->where('official', 'NS-CPK-TEACHER')->value('id');
        foreach ($body['levels']['level-primary-4']['items'] as $item) {
            if ($item['status'] === 'optional') {
                continue;
            }
            $code = $item['status'] === 'choice' ? json_decode(DB::table('catalog')->where(['type' => 'subject_choice', 'code' => $item['code']])->value('choices'), true)['subjects'][0] : $item['code'];
            $subject = DB::table('catalog')->where(['type' => 'subject', 'code' => $code])->value('id');
            if (! DB::table('teaching')->where(['class_id' => $class, 'subject' => $subject])->whereNull('ended')->exists()) {
                $this->as($hq);
                app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'teaching', 'class_id' => $class, 'subject' => $code]), 'staff', $teacher);
            }
        }
        if (! DB::table('teaching')->where(['class_id' => $class, 'person_id' => $teacher])->whereNull('subject')->whereNull('ended')->exists()) {
            $this->as($hq);
            app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'teaching', 'class_id' => $class]), 'staff', $teacher);
        }
    }

    private function tagOnly(int $personId): void
    {
        $person = DB::table('people')->find($personId);
        $extra = json_decode($person->extra ?? '{}', true) ?: [];
        if (($extra['sample'] ?? null) !== true) {
            DB::table('people')->where('id', $personId)->update(['extra' => json_encode(['sample' => true] + $extra)]);
        }
    }

    /** NSUBEB branding at the HQ unit. No official logo: the text placeholder is shown until NSUBEB supplies one. */
    private function branding(User $hq): void
    {
        $unit = DB::table('units')->where('code', self::HQ)->value('id');
        if (DB::table('definitions')->where(['family' => 'branding', 'code' => 'portal', 'unit_id' => $unit])->exists()) {
            return;
        }
        $this->as($hq);
        $id = \App\Ops::draft('branding', 'branding.manage', $unit, 'portal', 'NSUBEB branding', ['state_name' => 'Nasarawa State', 'board_name' => 'Nasarawa State Universal Basic Education Board',
            'short_name' => 'NSUBEB', 'primary' => '#2563eb', 'accent' => '#7c3aed', 'report_header' => ['Nasarawa State Universal Basic Education Board', 'Official logo to be supplied by NSUBEB'],
            'report_footer' => 'NSUBEB Education Management Information System. Sample data only.', 'signatory' => 'Executive Chairman', 'logo' => null, 'favicon' => null], today()->toDateString());
        \App\Ops::transition('branding', 'branding.manage', $id, 'publish');
    }

    /** Marks a person as sample data and links the login, as the registry account action does. */
    private function tag($person, User $user): void
    {
        $extra = json_decode($person->extra ?? '{}', true) ?: [];
        $changes = [];
        if (($extra['sample'] ?? null) !== true) {
            $changes['extra'] = json_encode(['sample' => true] + $extra);
        }
        if ((int) $person->user_id !== $user->id) {
            $changes['user_id'] = $user->id;
        }
        if ($changes) {
            DB::table('people')->where('id', $person->id)->update($changes);
            Registry::audit('sample.person.tagged', ['person' => $person->id, 'user' => $user->id]);
        }
    }
}
