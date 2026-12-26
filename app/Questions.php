<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The question bank: five kinds of question, maths and pictures, and two shelves. The central shelf belongs to SUBEB and
 * follows the workflow in App\Content; a school's shelf holds its teachers' own questions for tests in their classes.
 * mark() is the one place an answer is judged.
 */
class Questions
{
    const TYPES = ['single' => 'One correct answer', 'multiple' => 'Several correct answers', 'boolean' => 'True or false', 'short' => 'Short written answer', 'numeric' => 'Number'];

    const DIFFICULTY = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    const LETTERS = ['A', 'B', 'C', 'D', 'E'];

    public function __construct(private Education $e) {}

    // ---- Checking and marking ---------------------------------------------------------------------------------

    /**
     * Turns what was typed or read from a file into a stored question. Returns [columns, problems]; nothing is stored
     * while there is a problem. $in: type, body, image, options [[text, image, correct]], truth, accepted [words],
     * value, tolerance, explanation, marks, difficulty.
     */
    public static function build(array $in): array
    {
        $bad = [];
        $type = $in['type'] ?? '';
        isset(self::TYPES[$type]) || $bad[] = 'Choose the type of question.';
        $body = RichText::clean($in['body'] ?? '');
        $body === '' && empty($in['image']) && $bad[] = 'The question has no words and no picture.';
        mb_strlen($body) > 8000 && $bad[] = 'The question is too long.';
        $texts = [$in['body'] ?? '', $in['explanation'] ?? ''];
        $options = [];
        $answers = [];
        if (in_array($type, ['single', 'multiple'], true)) {
            foreach ($in['options'] ?? [] as $o) {
                $text = RichText::clean($o['text'] ?? '');
                if ($text === '' && empty($o['image'])) {
                    ! empty($o['correct']) && $bad[] = 'The correct answer points at an empty option.';

                    continue;
                }
                $texts[] = $o['text'] ?? '';
                ! empty($o['correct']) && $answers[] = count($options);
                $options[] = ['text' => $text] + (empty($o['image']) ? [] : ['image' => $o['image']]);
            }
            count($options) < 2 && $bad[] = 'Give at least two options.';
            count($options) > count(self::LETTERS) && $bad[] = 'Give at most five options, A to E.';
            $seen = array_map(fn ($o) => self::same($o['text']).($o['image'] ?? ''), $options);
            count($seen) !== count(array_unique($seen)) && $bad[] = 'Two options are the same.';
            $type === 'single' && count($answers) !== 1 && $bad[] = $answers ? 'Only one option may be correct. Choose "Several correct answers" for more.' : 'Mark the correct option.';
            $type === 'multiple' && count($answers) < 2 && $bad[] = 'Mark at least two correct options, or choose "One correct answer".';
        } elseif ($type === 'boolean') {
            $options = [['text' => 'True'], ['text' => 'False']];
            $v = (string) ($in['truth'] ?? '');
            in_array($v, ['0', '1'], true) ? $answers = [$v === '1' ? 0 : 1] : $bad[] = 'Say whether it is true or false.';
        } elseif ($type === 'short') {
            $answers = array_values(array_unique(array_filter(array_map(fn ($a) => trim((string) $a), (array) ($in['accepted'] ?? [])), 'strlen')));
            $answers || $bad[] = 'Give at least one accepted answer.';
            (count($answers) > 20 || array_filter($answers, fn ($a) => mb_strlen($a) > 100)) && $bad[] = 'Give at most 20 accepted answers of at most 100 letters.';
        } elseif ($type === 'numeric') {
            $v = self::number($in['value'] ?? null);
            $t = trim((string) ($in['tolerance'] ?? '')) === '' ? 0.0 : self::number($in['tolerance']);
            $v === null && $bad[] = 'The correct answer must be a number.';
            ($t === null || $t < 0) && $bad[] = 'The tolerance must be a number, 0 or more.';
            $answers = ['value' => $v, 'tolerance' => $t];
        }
        $marks = Results::tenths($in['marks'] ?? 1);
        ($marks === null || $marks < 5 || $marks > 200) && $bad[] = 'Marks must be from 0.5 to 20, with at most one decimal place.';
        $level = $in['difficulty'] ?? 'medium';
        isset(self::DIFFICULTY[$level]) || $bad[] = 'Difficulty must be easy, medium or hard.';
        foreach ($texts as $t) {
            if ($p = RichText::mathProblem($t)) {
                $bad[] = $p;
                break;
            }
        }
        $row = ['type' => $type, 'body' => $body, 'image' => $in['image'] ?? null, 'options' => json_encode($options), 'answers' => json_encode($answers), 'explanation' => RichText::clean($in['explanation'] ?? '') ?: null, 'marks' => ($marks ?? 10) / 10, 'difficulty' => $level];

        return [$row, array_values(array_unique($bad))];
    }

    /** Letters and digits that count when two texts are compared: no capitals, spaces or formatting. */
    private static function same(string $html): string
    {
        return preg_replace('/\s+/u', '', mb_strtolower(RichText::plain($html)));
    }

    /** The same question in a subject has the same mark, whatever its spaces, capitals or order of options. */
    public static function hash(array $row, int $subject): string
    {
        $sha = fn ($id) => $id ? (string) DB::table('private_files')->where('id', $id)->value('sha') : '';
        $options = array_map(fn ($o) => self::same($o['text']).$sha($o['image'] ?? null), json_decode($row['options'], true));
        sort($options);

        return hash('sha256', json_encode([$subject, self::same($row['body']), $sha($row['image'] ?? null), $row['type'] === 'boolean' ? [] : $options]));
    }

    /** Another live question with the same words, on the central shelf or the school's own. */
    public static function duplicate(string $hash, string $scope, int $unit, ?int $root = null): ?object
    {
        return DB::table('questions')->where('hash', $hash)->whereNotIn('state', ['archived', 'superseded'])->when($root, fn ($q) => $q->where('root_id', '!=', $root))
            ->where(fn ($q) => $scope === 'central' ? $q->where('scope', 'central') : $q->where('unit_id', $unit)->where('scope', 'school'))->first();
    }

    /** Reads 1,250 or 0.5 or -3 or 3/4. */
    public static function number($raw): ?float
    {
        $v = str_replace([' ', "\u{2212}"], ['', '-'], trim((string) $raw));
        $v = preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $v) ? str_replace(',', '', $v) : $v;
        if (preg_match('~^(-?\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$~', $v, $m)) {
            return (float) $m[2] ? (float) $m[1] / (float) $m[2] : null;
        }

        return preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $v) && strlen($v) <= 20 ? (float) $v : null;
    }

    /** What the learner sent, kept only if it fits the question. Null means no answer. */
    public static function answer(array $q, $raw)
    {
        if (in_array($q['type'], ['short', 'numeric'], true)) {
            $v = is_scalar($raw) ? trim(mb_substr((string) $raw, 0, 100)) : '';

            return $v === '' ? null : $v;
        }
        $picked = array_values(array_unique(array_map('intval', array_filter((array) $raw, fn ($v) => is_numeric($v) && isset($q['options'][(int) $v])))));
        sort($picked);

        return ! $picked ? null : ($q['type'] === 'multiple' ? $picked : [$picked[0]]);
    }

    /** True when the answer earns the marks. Several correct answers must all be chosen, and no wrong one. */
    public static function mark(array $q, $answer): bool
    {
        if ($answer === null) {
            return false;
        }
        if ($q['type'] === 'short') {
            return in_array(self::same(e($answer)), array_map(fn ($a) => self::same(e($a)), $q['answers']), true);
        }
        if ($q['type'] === 'numeric') {
            $n = self::number($answer);

            return $n !== null && abs($n - (float) $q['answers']['value']) <= (float) $q['answers']['tolerance'] + 1e-9;
        }
        $right = array_map('intval', $q['answers']);
        sort($right);

        return $right === array_map('intval', (array) $answer);
    }

    /** The copy of a question kept inside a test. */
    public static function copy(object $q): array
    {
        return ['id' => (int) $q->id, 'type' => $q->type, 'body' => $q->body, 'image' => $q->image, 'options' => json_decode($q->options, true), 'answers' => json_decode($q->answers, true), 'marks' => (float) $q->marks,
            'explanation' => $q->explanation, 'topic' => $q->topic, 'week' => $q->week, 'difficulty' => $q->difficulty];
    }

    /** The correct answer in words, for teachers and for the review after a test. */
    public static function key(array $q): string
    {
        return match ($q['type']) {
            'short' => e(implode(' or ', $q['answers'])),
            'numeric' => e(self::plainNumber($q['answers']['value'])).((float) $q['answers']['tolerance'] ? ' (give or take '.e(self::plainNumber($q['answers']['tolerance'])).')' : ''),
            'boolean' => $q['options'][$q['answers'][0]]['text'],
            default => implode(', ', array_map(fn ($a) => self::LETTERS[$a] ?? (string) ($a + 1), $q['answers'])),
        };
    }

    public static function plainNumber($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.');
    }

    /** Alternative text of the pictures in a list of questions: [file id => words]. */
    public static function alts(iterable $questions): array
    {
        $ids = [];
        foreach ($questions as $q) {
            $ids[] = $q['image'] ?? null;
            foreach ($q['options'] as $o) {
                $ids[] = $o['image'] ?? null;
            }
        }

        return DB::table('private_files')->whereIn('id', array_filter($ids))->pluck('alt', 'id')->all();
    }

    // ---- Access -----------------------------------------------------------------------------------------------

    /** Class levels and subjects a user may write questions for in a school: [level => [subjects]], or null for all. */
    public static function taught(int $unit): ?array
    {
        if (Ops::can('classes.all', $unit)) {
            return null;
        }
        $out = [];
        foreach (Ops::classes('cbt.manage', $unit) as $c) {
            $out[$c->level] = array_merge($out[$c->level] ?? [], Results::mySubjects($c)->pluck('id')->map(fn ($i) => (int) $i)->all());
        }

        return $out;
    }

    private static function teaches(int $unit, int $level, int $subject): bool
    {
        $t = self::taught($unit);

        return $t === null || in_array($subject, $t[$level] ?? [], true);
    }

    public static function maySee(object $q): bool
    {
        if ($q->scope === 'central') {
            return Content::reviews() || Content::mayWrite((int) $q->subject, (int) $q->level) || ($q->state === 'published' && Ops::can('cbt.manage'));
        }

        return Ops::can('cbt.manage', (int) $q->unit_id);
    }

    public static function mayEdit(object $q): bool
    {
        if ($q->scope === 'central') {
            return Content::editable($q) && Content::mayWrite((int) $q->subject, (int) $q->level);
        }

        return Ops::can('cbt.manage', (int) $q->unit_id) && $q->state !== 'archived' && ((int) $q->author === (int) auth()->id() || Ops::can('classes.all', (int) $q->unit_id)) && self::teaches((int) $q->unit_id, (int) $q->level, (int) $q->subject);
    }

    /** The shelf a page works on: [scope, unit]. */
    public static function shelf(Request $r): array
    {
        $scope = $r->validate(['scope' => 'nullable|in:central,school', 'unit' => 'nullable|integer'])['scope'] ?? (Content::assignments()->isNotEmpty() ? 'central' : 'school');
        if ($scope === 'central') {
            abort_unless(Content::assignments()->isNotEmpty() || Content::reviews() || Ops::can('cbt.manage'), 403);

            return ['central', Content::hq()];
        }
        $schools = Ops::units('cbt.manage')->where('kind', 'school');
        abort_if($schools->isEmpty(), 403);
        $unit = (int) ($r->integer('unit') ?: $schools->first()->id);
        abort_unless($schools->has($unit), 403);

        return ['school', $unit];
    }

    /** Choices of the form: ["level-subject" => words] the user may write for. */
    public static function pairs(string $scope, int $unit): array
    {
        if ($scope === 'central') {
            return Content::assignments()->mapWithKeys(fn ($d) => ["$d->level-$d->subject" => "$d->level_name · $d->subject_name"])->all();
        }
        $out = [];
        foreach (Ops::classes('cbt.manage', $unit)->where('current_session', 1) as $c) {
            foreach (Results::mySubjects($c) as $s) {
                $out["$c->level-$s->id"] = "$c->level_name · $s->name";
            }
        }

        return $out;
    }

    // ---- Pages ------------------------------------------------------------------------------------------------

    public function index(Request $r)
    {
        [$scope, $unit] = self::shelf($r);
        $f = array_filter($r->validate(['level' => 'nullable|integer', 'subject' => 'nullable|integer', 'type' => 'nullable|in:'.implode(',', array_keys(self::TYPES)), 'difficulty' => 'nullable|in:easy,medium,hard', 'state' => 'nullable|string|max:12', 'term' => 'nullable|integer|between:1,3', 'week' => 'nullable|integer|between:1,20', 'q' => 'nullable|string|max:80']));
        $rows = self::query($scope, $unit, $f)->orderByDesc('q.id')->paginate(25)->withQueryString();

        return view('questions.index', compact('scope', 'unit', 'f', 'rows') + ['schools' => Ops::units('cbt.manage')->where('kind', 'school'), 'subjects' => Ui::refs('subject'), 'levels' => Ui::refs('level'), 'write' => (bool) self::pairs($scope, $unit),
            'imports' => DB::table('question_imports')->where(['scope' => $scope, 'unit_id' => $unit, 'officer' => auth()->id()])->orderByDesc('id')->limit(10)->get()]);
    }

    /** Questions of a shelf that this user may see, with filters. */
    public static function query(string $scope, int $unit, array $f)
    {
        $q = DB::table('questions as q')->join('catalog as s', 's.id', 'q.subject')->leftJoin('catalog as l', 'l.id', 'q.level')->join('users as u', 'u.id', 'q.author')->where('q.scope', $scope)->select('q.*', 's.name as subject_name', 'l.name as level_name', 'u.name as author_name');
        if ($scope === 'school') {
            $q->where('q.unit_id', $unit);
        } elseif (! Content::reviews()) {
            $mine = Content::assignments();
            $q->where(function ($w) use ($mine) {
                Ops::can('cbt.manage') ? $w->where('q.state', 'published') : $w->whereRaw('1=0');
                foreach ($mine as $d) {
                    $w->orWhere(fn ($x) => $x->where(['q.subject' => $d->subject, 'q.level' => $d->level]));
                }
            });
        }
        foreach (['level', 'subject', 'type', 'difficulty', 'term', 'week', 'state'] as $k) {
            isset($f[$k]) && $q->where("q.$k", $f[$k]);
        }
        isset($f['state']) || $q->whereNotIn('q.state', ['archived', 'superseded']);
        if (isset($f['q'])) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('q.body', 'like', $like)->orWhere('q.topic', 'like', $like));
        }

        return $q;
    }

    public function form(Request $r, ?int $id = null)
    {
        $q = $id ? DB::table('questions')->find($id) : null;
        abort_if($id && ! $q, 404);
        if ($q) {
            abort_unless(self::mayEdit($q), 403);
            [$scope, $unit] = [$q->scope, (int) $q->unit_id];
        } else {
            [$scope, $unit] = self::shelf($r);
        }
        $pairs = self::pairs($scope, $unit);
        abort_unless($pairs, 403, $scope === 'central' ? 'You are not a subject developer now. SUBEB headquarters assigns developers.' : 'You have no class and subject here.');
        $pair = old('pair', $r->input('pair', $q ? "$q->level-$q->subject" : null));
        isset($pairs[$pair]) || $pair = array_key_first($pairs);
        $term = (int) old('term', $r->integer('term') ?: ($q->term ?? AcademicCalendar::current('term')->position ?? 1));
        [$level, $subject] = array_map('intval', explode('-', $pair));

        return view('questions.form', compact('q', 'scope', 'unit', 'pairs', 'pair', 'term') + ['items' => Content::items($level, $subject, min(3, max(1, $term))), 'alts' => $q ? self::alts([self::copy($q)]) : []]);
    }

    public function save(Request $r, ?int $id = null)
    {
        $old = $id ? DB::table('questions')->find($id) : null;
        abort_if($id && ! $old, 404);
        $old && abort_unless(self::mayEdit($old), 403);
        [$scope, $unit] = $old ? [$old->scope, (int) $old->unit_id] : self::shelf($r);
        $d = $r->validate(['pair' => ['required', 'regex:/^\d+-\d+$/'], 'type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'body' => 'nullable|string|max:6000', 'option' => 'array|max:5', 'option.*' => 'nullable|string|max:1500', 'correct' => 'array|max:5', 'correct.*' => 'integer|between:0,4',
            'truth' => 'nullable|in:0,1', 'accepted' => 'nullable|string|max:3000', 'value' => 'nullable|string|max:20', 'tolerance' => 'nullable|string|max:20', 'explanation' => 'nullable|string|max:6000', 'marks' => 'required|numeric', 'difficulty' => 'required|in:easy,medium,hard',
            'image' => 'nullable|file|max:5120', 'alt' => 'nullable|string|max:200', 'remove_image' => 'nullable|boolean', 'option_image' => 'array|max:5', 'option_image.*' => 'nullable|file|max:5120', 'option_alt' => 'array|max:5', 'option_alt.*' => 'nullable|string|max:200', 'option_remove' => 'array']);
        abort_unless(isset(self::pairs($scope, $unit)[$d['pair']]), 403, 'You cannot write questions for that class and subject.');
        [$level, $subject] = array_map('intval', explode('-', $d['pair']));
        $r->merge(['level' => $level, 'subject' => $subject]);
        $place = Content::place($r);
        $saved = DB::transaction(function () use ($r, $d, $old, $scope, $unit, $subject, $place) {
            $was = $old ? self::copy($old) : ['image' => null, 'options' => []];
            $in = ['type' => $d['type'], 'body' => $d['body'] ?? '', 'truth' => $d['truth'] ?? null, 'accepted' => preg_split('/\R/', $d['accepted'] ?? ''), 'value' => $d['value'] ?? null, 'tolerance' => $d['tolerance'] ?? null, 'explanation' => $d['explanation'] ?? '', 'marks' => $d['marks'], 'difficulty' => $d['difficulty'],
                'image' => $this->picture($r->file('image'), $d['alt'] ?? null, $r->boolean('remove_image') ? null : $was['image'], $unit, 'the question')];
            $choose = in_array($d['type'], ['single', 'multiple'], true);
            foreach ($choose ? range(0, 4) : [] as $i) {
                $in['options'][$i] = ['text' => $d['option'][$i] ?? '', 'correct' => in_array($i, array_map('intval', $d['correct'] ?? []), true),
                    'image' => $this->picture($r->file("option_image.$i"), $d['option_alt'][$i] ?? null, ! empty($d['option_remove'][$i]) ? null : ($was['options'][$i]['image'] ?? null), $unit, 'option '.self::LETTERS[$i])];
            }
            [$row, $bad] = self::build($in);
            $this->e->check(! $bad, implode(' ', $bad));
            $row['hash'] = self::hash($row, $subject);
            $same = self::duplicate($row['hash'], $scope, $unit, $old?->root_id);
            $this->e->check(! $same, 'This question is already in the bank (number '.($same->id ?? '').').');

            return self::store($old, $row + $place, $scope, $unit, $r->input('then') === 'draft' ? 'draft' : 'published');
        });
        // Written inside a test: the question joins that test, and the teacher stays on the test's page.
        if ($scope === 'school' && $r->filled('for_test')) {
            app(Cbt::class)->addQuestion($r->integer('for_test'), (int) $saved);

            return redirect('/cbt/tests/'.$r->integer('for_test').'/questions')->with('status', 'Question added to the test.')->with('write_again', $r->input('then') === 'another');
        }
        if ($r->input('then') === 'another') {
            return redirect('/questions/new?'.http_build_query(['scope' => $scope, 'unit' => $unit, 'pair' => $d['pair'], 'term' => $place['term']]))->with('status', 'Question saved. Write the next one.');
        }

        return redirect($scope === 'central' ? "/content/question/$saved" : "/questions/$saved")->with('status', 'Question saved.');
    }

    /** A new picture, or the one already there with its description. */
    private function picture($file, ?string $alt, ?string $old, int $unit, string $where): ?string
    {
        $alt = trim((string) $alt);
        if ($file) {
            $this->e->check(mb_strlen($alt) >= 3, "Describe the picture of $where in words, for learners who cannot see it.");

            return PrivateFiles::image($file, 'question', $unit, $file->getClientOriginalName(), $alt, 1200);
        }
        if ($old && $alt !== '') {
            DB::table('private_files')->where(['id' => $old, 'purpose' => 'question'])->update(['alt' => mb_substr($alt, 0, 200)]);
        }

        return $old;
    }

    /** Stores a checked question. Central ones start as drafts; a school's own is ready unless kept as a draft. */
    public static function store(?object $old, array $row, string $scope, int $unit, string $state = 'draft'): int
    {
        if ($scope === 'central') {
            if ($old) {
                Content::change('question', $old->id, $row);

                return $old->id;
            }

            return Content::start('question', $row + ['scope' => 'central', 'unit_id' => Content::hq()]);
        }
        if ($old) {
            DB::table('questions')->where('id', $old->id)->update($row + ['state' => $state, 'updated_at' => now()]);
            Registry::audit('cbt.question.changed', ['id' => $old->id, 'before' => ['body' => $old->body, 'options' => $old->options, 'answers' => $old->answers]]);

            return $old->id;
        }
        $id = DB::table('questions')->insertGetId($row + ['scope' => 'school', 'unit_id' => $unit, 'state' => $state, 'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('questions')->where('id', $id)->update(['root_id' => $id]);
        Registry::audit('cbt.question', ['id' => $id]);

        return $id;
    }

    public function show(int $id)
    {
        $q = DB::table('questions as q')->join('catalog as s', 's.id', 'q.subject')->leftJoin('catalog as l', 'l.id', 'q.level')->join('users as u', 'u.id', 'q.author')->where('q.id', $id)->select('q.*', 's.name as subject_name', 'l.name as level_name', 'u.name as author_name')->first();
        abort_unless($q, 404);
        abort_unless(self::maySee($q), 403);
        if ($q->scope === 'central' && (Content::reviews() || Content::mayWrite((int) $q->subject, (int) $q->level))) {
            return redirect("/content/question/$id");
        }

        return view('questions.show', ['q' => $q, 'copy' => self::copy($q), 'edit' => self::mayEdit($q)]);
    }

    /** A school's own question: ready for tests, or taken out. Tests that used it keep their copy. */
    public function state(Request $r, int $id)
    {
        $to = $r->validate(['state' => 'required|in:published,archived'])['state'];
        $q = DB::table('questions')->where('scope', 'school')->find($id);
        abort_unless($q, 404);
        abort_unless(self::mayEdit($q), 403);
        DB::table('questions')->where('id', $id)->update(['state' => $to, 'updated_at' => now()]);
        Registry::audit('cbt.question.'.$to, ['id' => $id]);

        return redirect($to === 'archived' ? "/questions?scope=school&unit=$q->unit_id" : "/questions/$id")->with('status', $to === 'archived' ? 'Question taken out of the bank. Tests that used it keep their copy.' : 'The question can now be used in tests.');
    }

    /** May the signed-in person see this picture? Staff: through a question or import they may see. Learners: in a test they started, and in practice they may take now, so that a device can keep it. */
    public static function mayPicture(string $id): bool
    {
        $me = Ops::me();
        if ($me?->kind === 'learner') {
            return DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where('a.person_id', $me->id)->where('t.questions', 'like', "%$id%")->exists() || (($mine = LearnerOptions::mine()) && Learn::practiceShows($mine, $id));
        }
        foreach (DB::table('questions')->where(fn ($q) => $q->where('image', $id)->orWhere('options', 'like', "%$id%"))->get() as $q) {
            if (self::maySee($q)) {
                return true;
            }
        }
        if (DB::table('question_imports')->where('officer', auth()->id())->where('payload', 'like', "%$id%")->exists()) {
            return true;
        }
        foreach (DB::table('cbt_tests')->where('questions', 'like', "%$id%")->get() as $t) {
            if (Cbt::maySee($t)) {
                return true;
            }
        }

        return false;
    }
}
