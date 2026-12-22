<?php

namespace App\Seeding;

use App\AcademicCalendar;
use App\Models\User;
use App\Grading;
use App\Ops;
use App\ResultFormat;
use App\Standards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4A reference standards for Nasarawa, written through App\Standards (the same validation as the HQ pages).
 * Idempotent: a value is written only when it differs; a definition is drafted only when no version with the same code
 * exists. Drafts are made by $author and published by $publisher, so the second-officer rule is honoured.
 * Sources and provisional items are recorded in docs/subeb/CONFIGURATION_REGISTER.md.
 */
class AcademicStandards
{
    const EDUCATION = ['education-early-childhood' => ['ECCDE', 'ECCDE', 1], 'education-primary' => ['Primary', 'PRY', 2], 'education-junior-secondary' => ['Junior Secondary', 'JSS', 3]];

    // code => [name, education code, order]; progression follows the order.
    const LEVELS = [
        'level-early-childhood-1' => ['ECCDE 1', 'education-early-childhood', 1], 'level-early-childhood-2' => ['ECCDE 2', 'education-early-childhood', 2],
        'level-primary-1' => ['Primary 1', 'education-primary', 3], 'level-primary-2' => ['Primary 2', 'education-primary', 4], 'level-primary-3' => ['Primary 3', 'education-primary', 5],
        'level-primary-4' => ['Primary 4', 'education-primary', 6], 'level-primary-5' => ['Primary 5', 'education-primary', 7], 'level-primary-6' => ['Primary 6', 'education-primary', 8],
        'level-junior-secondary-1' => ['JSS 1', 'education-junior-secondary', 9], 'level-junior-secondary-2' => ['JSS 2', 'education-junior-secondary', 10], 'level-junior-secondary-3' => ['JSS 3', 'education-junior-secondary', 11],
    ];

    // classification code => [name, order, education codes]
    const TYPES = [
        'early-childhood' => ['ECCE', 1, ['education-early-childhood']],
        'primary' => ['Primary school without ECCE', 2, ['education-primary']],
        'primary-eccde' => ['Primary school with ECCE', 3, ['education-early-childhood', 'education-primary']],
        'junior-secondary' => ['Junior Secondary School', 4, ['education-junior-secondary']],
    ];

    // code => [name, short name]. Codes are stable; names follow the NERDC 2025 list.
    const SUBJECTS = [
        'subject-english' => ['English Studies', 'ENG'], 'subject-mathematics' => ['Mathematics', 'MTH'],
        'subject-hausa' => ['Hausa', 'HAU'], 'subject-yoruba' => ['Yoruba', 'YOR'], 'subject-igbo' => ['Igbo', 'IGB'],
        'subject-basic-science' => ['Basic Science', 'BSC'], 'subject-basic-science-technology' => ['Basic Science and Technology', 'BST'], 'subject-intermediate-science' => ['Intermediate Science', 'ISC'],
        'subject-phe' => ['Physical and Health Education', 'PHE'], 'subject-basic-digital-literacy' => ['Basic Digital Literacy', 'BDL'], 'subject-digital-technologies' => ['Digital Technologies', 'DGT'],
        'subject-crs' => ['Christian Religious Studies', 'CRS'], 'subject-irs' => ['Islamic Studies', 'IS'],
        'subject-nigerian-history' => ['Nigerian History', 'HIS'], 'subject-social-citizenship' => ['Social and Citizenship Studies', 'SCS'], 'subject-cca' => ['Cultural and Creative Arts', 'CCA'],
        'subject-pre-vocational' => ['Pre-vocational Studies', 'PVS'], 'subject-french' => ['French', 'FRE'], 'subject-arabic' => ['Arabic Language', 'ARB'],
        'subject-solar-pv' => ['Solar PV Installation and Maintenance', 'SPV'], 'subject-fashion-design' => ['Fashion Design and Garment Making', 'FDG'], 'subject-livestock-farming' => ['Livestock Farming', 'LVF'],
        'subject-beauty-cosmetology' => ['Beauty and Cosmetology', 'BTC'], 'subject-computer-gsm-repairs' => ['Computer Hardware and GSM Repairs', 'CGR'], 'subject-horticulture' => ['Horticulture and Crop Production', 'HCP'],
        'subject-pre-literacy' => ['Pre-literacy', 'PLT'], 'subject-pre-numeracy' => ['Pre-numeracy', 'PNM'], 'subject-science-health-habits' => ['Basic Science and Health Habits', 'SHH'],
        'subject-creative-arts' => ['Creative Arts', 'CRA'], 'subject-social-norms' => ['Social Norms', 'SNM'], 'subject-physical-development' => ['Physical Development', 'PDV'],
    ];

    // Subject classifications (owner, 18 December 2026). A subject in a choice group, or French or Arabic, is Optional; the rest are Core.
    const CATEGORIES = ['subject-category-core' => ['Core', 1], 'subject-category-optional' => ['Optional', 2]];

    const OPTIONAL = ['subject-french', 'subject-arabic'];

    const GROUPS = [
        'choice-nigerian-language' => ['Nigerian Language', 1, ['subject-hausa', 'subject-yoruba', 'subject-igbo']],
        'choice-religious-studies' => ['Religious Studies', 1, ['subject-crs', 'subject-irs']],
        'choice-trade' => ['Trade subject', 1, ['subject-solar-pv', 'subject-fashion-design', 'subject-livestock-farming', 'subject-beauty-cosmetology', 'subject-computer-gsm-repairs', 'subject-horticulture']],
    ];

    // Revised Basic Education Curriculum (NERDC 2025). [min, max, [code => status]] in report order.
    const LOWER = ['subject-english' => 'core', 'subject-mathematics' => 'core', 'choice-nigerian-language' => 'choice', 'subject-basic-science' => 'core', 'subject-phe' => 'core',
        'choice-religious-studies' => 'choice', 'subject-nigerian-history' => 'core', 'subject-social-citizenship' => 'core', 'subject-cca' => 'core', 'subject-arabic' => 'optional'];

    const UPPER = ['subject-english' => 'core', 'subject-mathematics' => 'core', 'choice-nigerian-language' => 'choice', 'subject-basic-science-technology' => 'core', 'subject-phe' => 'core',
        'subject-basic-digital-literacy' => 'core', 'choice-religious-studies' => 'choice', 'subject-nigerian-history' => 'core', 'subject-social-citizenship' => 'core', 'subject-cca' => 'core',
        'subject-pre-vocational' => 'core', 'subject-french' => 'optional', 'subject-arabic' => 'optional'];

    const JUNIOR = ['subject-english' => 'core', 'subject-mathematics' => 'core', 'choice-nigerian-language' => 'choice', 'subject-intermediate-science' => 'core', 'subject-phe' => 'core',
        'subject-digital-technologies' => 'core', 'choice-religious-studies' => 'choice', 'subject-nigerian-history' => 'core', 'subject-social-citizenship' => 'core', 'subject-cca' => 'core',
        'choice-trade' => 'choice', 'subject-french' => 'optional', 'subject-arabic' => 'optional'];

    const ECCDE = ['subject-pre-literacy' => 'provisional', 'subject-pre-numeracy' => 'provisional', 'choice-nigerian-language' => 'provisional', 'subject-science-health-habits' => 'provisional',
        'subject-creative-arts' => 'provisional', 'subject-social-norms' => 'provisional', 'subject-physical-development' => 'provisional'];

    // code => [title, education levels, grades].
    const GRADING = [
        'nsubeb-standard' => ['NSUBEB Standard Grading', ['education-early-childhood', 'education-primary', 'education-junior-secondary'], [
            ['min' => 80, 'max' => 100, 'grade' => 'A', 'remark' => 'Excellent'], ['min' => 70, 'max' => 79.99, 'grade' => 'B', 'remark' => 'Very Good'], ['min' => 60, 'max' => 69.99, 'grade' => 'C', 'remark' => 'Good'],
            ['min' => 50, 'max' => 59.99, 'grade' => 'D', 'remark' => 'Pass'], ['min' => 40, 'max' => 49.99, 'grade' => 'E', 'remark' => 'Fair'], ['min' => 0, 'max' => 39.99, 'grade' => 'F', 'remark' => 'Fail']]],
    ];

    // education level => [CA marks, exam marks]. Starting points from the owner's examples; HQ changes them in the app.
    // ECCE starts with comment results (no CA or exam). HQ can change it to marks.
    const FORMATS = ['education-early-childhood' => [[], ''], 'education-primary' => [[20, 20], 60], 'education-junior-secondary' => [[10, 10, 20], 60]];

    const TRAITS = ['behaviour_domain-affective' => ['Punctuality', 'Honesty', 'Attentiveness', 'Sense of Responsibility'], 'behaviour_domain-psychomotor' => ['Handwriting', 'Handling Tools', 'Creativity', 'Submission of Assignments']];

    const RATINGS = [5 => 'Excellent', 4 => 'Very Good', 3 => 'Satisfactory', 2 => 'Poor', 1 => 'Very Poor'];

    // Written for this portal. One line per average band: range | class teacher | head teacher.
    const COMMENTS = "80 - 100 | Excellent work this term. Keep up the steady effort and careful study habits. | An outstanding result. Well done, and keep aiming high.\n"
        ."70 - 79.99 | A very good result. More practice in the weaker subjects will lift the average further. | Very good performance. With consistent effort, excellence is within reach.\n"
        ."60 - 69.99 | A good result. Regular revision and active class participation will bring further improvement. | Good work. Keep building on this progress next term.\n"
        ."50 - 59.99 | A fair pass. More practice and closer attention to class work are needed. | A pass. More effort and regular study are expected next term.\n"
        ."40 - 49.99 | Below expectations. Extra practice at school and support at home are needed. | More effort is needed. Parents are encouraged to support daily study.\n"
        ."0 - 39.99 | A weak result. A support plan agreed with the class teacher is recommended. | This result is a concern. Please see the head teacher to agree a support plan.";

    // Sessions have only a name; each term records its vacation date and the date the next term resumes.
    // Term starts and ends are derived from these (AcademicCalendar::deriveTermDates). The earliest term on record
    // has no earlier resumption date, so its start is FIRST_TERM_STARTS (sample value).
    const FIRST_TERM_STARTS = '2025-09-15';

    const SESSIONS = [
        '2025-2026' => ['2025/2026', [['2025-12-12', '2026-01-05'], ['2026-04-02', '2026-04-20'], ['2026-07-24', '2026-09-14']]],
        '2026-2027' => ['2026/2027', [['2026-12-18', '2027-01-11'], ['2027-04-09', '2027-04-26'], ['2027-07-23', '2027-09-13']]],
    ];

    public function __construct(private User $author, private User $publisher, private \Closure $as) {}

    private function post(string $page, array $data): void
    {
        ($this->as)($this->author);
        app(Standards::class)->save(Request::create('/', 'POST', $data), $page);
    }

    private function differs($row, array $want): bool
    {
        return ! $row || collect($want)->contains(fn ($v, $k) => (string) ($row->$k ?? '') !== (string) $v);
    }

    public function run(): void
    {
        $this->levels();
        $this->types();
        $this->subjects();
        $this->calendar();
        $this->definitions();
        $this->behaviour();
    }

    private function levels(): void
    {
        foreach (self::EDUCATION as $code => [$name, $short, $pos]) {
            $row = DB::table('catalog')->where(['type' => 'education', 'code' => $code])->first();
            if ($this->differs($row, ['name' => $name, 'short_name' => $short, 'position' => $pos, 'active' => 1])) {
                $this->post('levels', ['action' => 'education', 'id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'short_name' => $short, 'position' => $pos, 'active' => 1]);
            }
        }
        $codes = array_keys(self::LEVELS);
        // Two passes: create every level first, then set progression to the next level in order.
        foreach ([false, true] as $link) {
            foreach (self::LEVELS as $code => [$name, $edu, $pos]) {
                $row = DB::table('catalog')->where(['type' => 'level', 'code' => $code])->first();
                $nextCode = $codes[array_search($code, $codes) + 1] ?? null;
                $next = $link && $nextCode ? DB::table('catalog')->where(['type' => 'level', 'code' => $nextCode])->value('id') : null;
                $have = $row ? DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $row->id])->value('target_id') : null;
                $parent = DB::table('catalog')->where(['type' => 'education', 'code' => $edu])->value('id');
                if ($this->differs($row, ['name' => $name, 'position' => $pos, 'parent_id' => $parent, 'active' => 1]) || ($link && (int) $have !== (int) $next)) {
                    $this->post('levels', ['action' => 'level', 'id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'parent_id' => $parent, 'position' => $pos, 'active' => 1, 'next' => $link ? $next : $have]);
                }
            }
        }
    }

    private function types(): void
    {
        foreach (self::TYPES as $code => [$name, $pos, $edus]) {
            $row = DB::table('classifications')->where('code', $code)->first();
            $want = DB::table('catalog')->where('type', 'education')->whereIn('code', $edus)->pluck('id')->sort()->values()->all();
            $have = $row ? DB::table('classification_levels')->where('classification_id', $row->id)->pluck('education')->sort()->values()->all() : null;
            if ($this->differs($row, ['name' => $name, 'position' => $pos, 'active' => 1]) || $want != $have) {
                $this->post('school-types', ['id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'position' => $pos, 'active' => 1, 'educations' => $want]);
            }
        }
    }

    /**
     * NSUBEB has four school types (owner, 19 December 2026). Every other type is deleted when nothing uses it.
     * A type that old records still use (retired DEMO, DEV and QA schools or school history) cannot be deleted; it is
     * set inactive and is not listed. Called by nsubeb:demo-seed after the sample schools have their types.
     */
    public function removeOtherTypes(): void
    {
        foreach (DB::table('classifications')->whereNotIn('code', array_keys(self::TYPES))->get() as $t) {
            if (DB::table('units')->where(['classification_id' => $t->id, 'active' => 1])->exists()) {
                continue;
            }
            if (! Standards::usage('classifications', $t)) {
                $this->post('school-types', ['action' => 'delete', 'id' => $t->id]);
            } elseif ($t->active) {
                $this->post('school-types', ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'position' => $t->position, 'active' => 0,
                    'educations' => DB::table('classification_levels')->where('classification_id', $t->id)->pluck('education')->all()]);
            }
        }
    }

    private function subjects(): void
    {
        foreach (self::CATEGORIES as $code => [$name, $pos]) {
            $row = DB::table('catalog')->where(['type' => 'subject_category', 'code' => $code])->first();
            if ($this->differs($row, ['name' => $name, 'position' => $pos, 'active' => 1])) {
                $this->post('subjects', ['action' => 'category', 'id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'position' => $pos, 'active' => 1]);
            }
        }
        $optional = array_merge(self::OPTIONAL, ...array_column(self::GROUPS, 2));
        $category = fn ($code) => (int) DB::table('catalog')->where(['type' => 'subject_category', 'code' => in_array($code, $optional, true) ? 'subject-category-optional' : 'subject-category-core'])->value('id');
        $pos = 0;
        foreach (self::SUBJECTS as $code => [$name, $short]) {
            $row = DB::table('catalog')->where(['type' => 'subject', 'code' => $code])->first();
            $pos++;
            if ($this->differs($row, ['name' => $name, 'short_name' => $short, 'position' => $pos, 'active' => 1, 'parent_id' => $category($code)])) {
                $this->post('subjects', ['action' => 'subject', 'id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'short_name' => $short, 'position' => $pos, 'active' => 1, 'parent_id' => $category($code),
                    'help' => str_starts_with($code, 'subject-pre-') || in_array($code, ['subject-science-health-habits', 'subject-creative-arts', 'subject-social-norms', 'subject-physical-development'], true) ? 'ECCDE learning area (provisional, to be confirmed by NSUBEB)' : null]);
            }
        }
        foreach (self::GROUPS as $code => [$name, $choose, $members]) {
            $row = DB::table('catalog')->where(['type' => 'subject_choice', 'code' => $code])->first();
            if (! $row || json_decode($row->choices, true) !== ['choose' => $choose, 'subjects' => $members] || $row->name !== $name) {
                $this->post('subjects', ['action' => 'group', 'id' => $row->id ?? null, 'code' => $code, 'name' => $name, 'position' => 0, 'active' => 1, 'choose' => $choose, 'members' => $members]);
            }
        }
    }

    private function calendar(): void
    {
        // Legacy sessions from earlier test fixtures overlap the real calendar; they are retired (inactive), never deleted.
        $legacy = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->whereNotIn('code', array_keys(self::SESSIONS))->where('code', 'like', 'qa%')->pluck('id');
        if ($legacy->isNotEmpty()) {
            DB::table('catalog')->whereIn('id', $legacy)->orWhereIn('parent_id', $legacy)->update(['active' => 0, 'eligible' => 0]);
            \App\Registry::audit('calendar.legacy.retired', ['sessions' => $legacy]);
        }
        foreach (self::SESSIONS as $code => [$name, $terms]) {
            $s = DB::table('catalog')->where(['type' => 'session', 'code' => $code])->first();
            if (! $s) {
                $this->post('calendar', ['action' => 'session', 'name' => $name]);
                $s = DB::table('catalog')->where(['type' => 'session', 'code' => $code])->first();
            }
            foreach ($terms as $i => [$vac, $res]) {
                $tcode = "$code-t".($i + 1);
                if (! DB::table('catalog')->where(['type' => 'term', 'code' => $tcode])->exists()) {
                    $this->post('calendar', ['action' => 'term', 'parent_id' => $s->id, 'position' => $i + 1, 'vacation' => $vac, 'resumption' => $res]);
                    if ($tcode === '2025-2026-t1') {
                        DB::table('catalog')->where('code', $tcode)->whereNull('starts')->update(['starts' => self::FIRST_TERM_STARTS]);
                        AcademicCalendar::spanFromTerms($s->id);
                    }
                }
            }
        }
        ($this->as)($this->publisher);
        $id = fn ($code) => (int) DB::table('catalog')->whereIn('type', ['session', 'term'])->where('code', $code)->value('id');
        $status = fn ($code) => AcademicCalendar::status(DB::table('catalog')->find($id($code)));
        // 2025/2026 ran and is closed. 2026/2027 is open with First Term current; Second and Third Term stay planned.
        if ($status('2025-2026') === 'planned') {
            AcademicCalendar::setStatus($id('2025-2026'), 'open');
            AcademicCalendar::setStatus($id('2025-2026'), 'closed', 'Session ended (sample calendar)');
        }
        // Not when headquarters has made another session current: then 2026/2027 is still to come and stays planned.
        if ($status('2026-2027') === 'planned' && ! DB::table('catalog')->where(['type' => 'session', 'eligible' => 1])->exists()) {
            AcademicCalendar::setStatus($id('2026-2027'), 'open');
            AcademicCalendar::setStatus($id('2026-2027-t1'), 'open');
        }
        // Only a first run picks the current session and term. Once HQ has chosen, closed or moved on in the calendar,
        // re-running the seed keeps that choice.
        $current = fn ($type) => DB::table('catalog')->where(['type' => $type, 'eligible' => 1])->exists();
        if (! $current('session') && $status('2026-2027') !== 'closed') {
            AcademicCalendar::makeCurrent($id('2026-2027'));
        }
        if (! $current('term') && $status('2026-2027-t1') !== 'closed' && DB::table('catalog')->where(['id' => $id('2026-2027'), 'eligible' => 1])->exists()) {
            AcademicCalendar::makeCurrent($id('2026-2027-t1'));
        }
    }

    private function definitions(): void
    {
        $hq = Standards::hq();
        $exists = fn ($family, $code) => DB::table('definitions')->where(['family' => $family, 'code' => $code, 'unit_id' => $hq])->exists();
        $publish = function (string $family, string $right, string $code) use ($hq) {
            $draft = DB::table('definitions')->where(['family' => $family, 'code' => $code, 'unit_id' => $hq, 'state' => 'draft'])->orderByDesc('version')->first();
            if ($draft) {
                ($this->as)($this->publisher);
                Ops::transition($family, $right, $draft->id, 'publish');
            }
        };
        $from = self::FIRST_TERM_STARTS;
        $levels = fn ($status, array $codes, $min, $max) => collect($codes)->mapWithKeys(fn ($l) => [$l => ['min' => $min, 'max' => $max,
            'items' => collect($status)->map(fn ($s, $c) => ['code' => $c, 'status' => $s])->values()->map(fn ($it, $i) => $it + ['order' => $i + 1])->all()]])->all();
        if (! $exists('curriculum', 'nerdc-2025')) {
            ($this->as)($this->author);
            $body = ['session' => '2025-2026', 'source' => 'Revised Basic Education Curriculum, NERDC 2025: approved subject list signed 8 September 2025, published by the Federal Ministry of Education.',
                'provisional' => ['level-early-childhood-1', 'level-early-childhood-2'], 'provisional_note' => 'Provisional — to be confirmed by NSUBEB',
                'levels' => Standards::curriculumBody($levels(self::ECCDE, ['level-early-childhood-1', 'level-early-childhood-2'], 7, 7)
                    + $levels(self::LOWER, ['level-primary-1', 'level-primary-2', 'level-primary-3'], 9, 10)
                    + $levels(self::UPPER, ['level-primary-4', 'level-primary-5', 'level-primary-6'], 11, 13)
                    + $levels(self::JUNIOR, ['level-junior-secondary-1', 'level-junior-secondary-2', 'level-junior-secondary-3'], 12, 14))];
            Ops::draft('curriculum', 'subjects.manage', $hq, 'nerdc-2025', 'Revised Basic Education Curriculum (NERDC 2025)', $body, $from);
            $publish('curriculum', 'subjects.manage', 'nerdc-2025');
        }
        // Grading systems are used as soon as they are saved. One already made by the owner for a level is left alone,
        // and one the owner deleted is not brought back.
        $graded = fn ($education) => Grading::systems()->contains(fn ($s) => $s->education->has($education));
        $deleted = fn ($code) => DB::table('audit_events')->where('action', 'standards.grading.deleted')->where('details', 'like', '{"code":"'.$code.'"%')->exists();
        foreach (self::GRADING as $code => [$title, $levels, $grades]) {
            if (! $exists('grading_system', $code) && ! $deleted($code) && ! collect($levels)->contains($graded)) {
                ($this->as)($this->author);
                $body = ['bands' => array_map(fn ($g, $i) => $g + ['key' => $i + 1], $grades, array_keys($grades)), 'next' => count($grades) + 1, 'education' => $levels, 'levels' => [], 'sessions' => [],
                    'components' => [], 'behaviour_scale' => 5, 'pass_mark' => 40];
                Ops::transition('grading_system', 'grading.manage', Ops::draft('grading_system', 'grading.manage', $hq, $code, $title, $body, $from), 'publish');
            }
        }
        foreach (self::FORMATS as $education => [$cas, $exam]) {
            $level = ResultFormat::levels()->get($education);
            $type = $cas ? 'marks' : 'comments';
            // The first version of the ECCE format (before HQ could choose comment results) is replaced.
            $first = $type === 'comments' && $level->format && ! isset(json_decode($level->format->body, true)['type']);
            if ((! $level->format || $first) && $level->grading) {
                $this->post('formats', ['education' => $education, 'type' => $type, 'cas' => count($cas) ?: null, 'ca' => array_map('strval', $cas), 'exam' => (string) $exam, 'show' => ResultFormat::defaults($type === 'comments')]);
            }
        }
        if (! $exists('comment_bank', 'standard')) {
            $lines = collect(explode("\n", self::COMMENTS))->map(fn ($l) => array_map('trim', explode('|', $l)));
            $ranges = $lines->map(fn ($l) => array_map('trim', explode('-', $l[0])));
            $this->post('behaviour', ['action' => 'comments', 'min' => $ranges->pluck(0)->all(), 'max' => $ranges->pluck(1)->all(), 'teacher' => $lines->pluck(1)->all(), 'head' => $lines->pluck(2)->all()]);
        }
    }

    /** Adds the sample skills and ratings that are missing. What HQ changed or deleted stays as HQ left it. */
    private function behaviour(): void
    {
        $missing = fn ($code) => ! DB::table('catalog')->where('code', $code)->exists()
            && ! DB::table('audit_events')->where('action', 'standards.deleted')->where('details', 'like', '%"code":"'.$code.'"%')->exists();
        foreach (self::TRAITS as $domain => $traits) {
            $names = array_values(array_filter($traits, fn ($name) => $missing('behaviour-'.\Illuminate\Support\Str::slug($name))));
            if ($names) {
                $this->post('behaviour', ['action' => 'traits', 'parent_id' => DB::table('catalog')->where(['type' => 'behaviour_domain', 'code' => $domain])->value('id'), 'name' => $names]);
            }
        }
        $ratings = array_filter(self::RATINGS, fn ($value) => $missing("rating-$value"), ARRAY_FILTER_USE_KEY);
        if ($ratings) {
            $this->post('behaviour', ['action' => 'ratings', 'value' => array_keys($ratings), 'label' => array_values($ratings)]);
        }
    }
}
