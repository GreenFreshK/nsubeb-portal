<?php

namespace App\Reports;

use App\Content;
use App\Questions;
use App\Registry;
use App\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * How SUBEB's questions work: how many learners get each right, and whether it separates strong learners from weak ones.
 * Only the first answer of each learner counts, because practice may be taken many times. Developers see the subjects
 * and classes they are assigned now; HQ reviewers see all.
 */
class QuestionStatistics extends Definition
{
    // Fewer answers than this say nothing about a question, so no figure is shown.
    const FEWEST = 10;

    // The usual share of learners in the upper and the lower group when discrimination is worked out.
    const GROUP = 0.27;

    private array $pairs = [];

    public function key(): string
    {
        return 'question-statistics';
    }

    public function title(): string
    {
        return 'Question statistics';
    }

    public function permission(): string
    {
        return 'content.review';
    }

    /** Class levels and subjects this person may see: ["level-subject" => name]. */
    public static function pairs(): array
    {
        if (! Content::reviews()) {
            return Questions::pairs('central', 0);
        }

        return DB::table('questions as q')->join('catalog as l', 'l.id', 'q.level')->join('catalog as s', 's.id', 'q.subject')->where('q.scope', 'central')->distinct()->orderBy('l.position')->orderBy('s.name')->get(['q.level', 'q.subject', 'l.name as level_name', 's.name as subject_name', 'l.position'])
            ->mapWithKeys(fn ($x) => ["$x->level-$x->subject" => "$x->level_name · $x->subject_name"])->all();
    }

    public function filters(Request $r): array
    {
        $this->pairs = self::pairs();
        abort_unless($this->pairs || Content::reviews(), 403);
        $pair = $r->validate(['pair' => ['nullable', 'regex:/^\d+-\d+$/']])['pair'] ?? null;
        abort_if($pair && ! isset($this->pairs[$pair]), 403);

        return ['pair' => $pair ?? (string) array_key_first($this->pairs)];
    }

    public function describe(array $f): array
    {
        return ['Class and subject' => $this->pairs[$f['pair']] ?? '-', 'Counted' => 'The first answer of each learner'];
    }

    public function scope(): string
    {
        return 'All schools';
    }

    public function columns(): array
    {
        return ['name' => ['label' => 'Question', 'type' => 'text'], 'topic' => ['label' => 'Topic', 'type' => 'text'], 'type' => ['label' => 'Type', 'type' => 'text'], 'answers' => ['label' => 'Learners', 'type' => 'int'],
            'right' => ['label' => 'Right', 'type' => 'text'], 'split' => ['label' => 'Discrimination', 'type' => 'text'], 'advice' => ['label' => 'Advice', 'type' => 'text']];
    }

    public function series(): array
    {
        return ['right' => ['Right answers', 'main']];
    }

    public function percent(): bool
    {
        return true;
    }

    public function bar(array $row): array
    {
        return ['right' => (float) $row['right']];
    }

    /**
     * [share right, discrimination, advice] of one question. Discrimination is the share right in the top 27% of
     * learners (by their whole test) less the share right in the bottom 27%: from -1 to 1.
     *
     * @param  list<array{0: bool, 1: float}>  $answers  right or not, and the learner's share of the whole test
     */
    public static function judge(array $answers): array
    {
        $n = count($answers);
        if ($n < self::FEWEST) {
            return [null, null, 'Too few answers yet'];
        }
        usort($answers, fn ($a, $b) => $b[1] <=> $a[1]);
        $g = max(1, (int) round($n * self::GROUP));
        $right = fn ($x) => count(array_filter($x, fn ($a) => $a[0]));
        $p = $right($answers) / $n;
        $d = ($right(array_slice($answers, 0, $g)) - $right(array_slice($answers, -$g))) / $g;
        $advice = match (true) {
            $d < 0 => 'Check the answer key',
            $p < 0.2 => 'Very hard: check it',
            $p >= 0.9 => 'Very easy',
            $d < 0.2 => 'Does not separate learners well',
            default => 'Good',
        };

        return [$p, $d, $advice];
    }

    public function rows(array $f): array
    {
        if (! $f['pair']) {
            return [];
        }
        [$level, $subject] = array_map('intval', explode('-', $f['pair']));
        $questions = DB::table('questions')->where(['scope' => 'central', 'level' => $level, 'subject' => $subject])->whereIn('state', ['published', 'superseded'])->orderBy('term')->orderBy('week')->orderBy('id')->limit(Reports::MAX_ROWS)->get();
        $seen = [];
        $answers = [];
        $all = DB::table('cbt_answers as x')->join('cbt_attempts as a', 'a.id', 'x.attempt_id')->whereIn('x.question_id', $questions->pluck('id'))->whereNotNull('a.submitted_at')->orderBy('a.id')->select(['x.question_id', 'a.person_id', 'x.marks', 'a.score', 'a.maximum as best']);
        foreach ($all->cursor() as $x) {
            if (! isset($seen["$x->question_id-$x->person_id"])) {
                $seen["$x->question_id-$x->person_id"] = true;
                $answers[$x->question_id][] = [(float) $x->marks > 0, (float) $x->best > 0 ? $x->score / $x->best : 0.0];
            }
        }
        $hq = Content::hq();

        return $questions->map(function ($q) use ($answers, $hq) {
            [$p, $d, $advice] = self::judge($answers[$q->id] ?? []);

            return ['name' => "$q->id. ".(RichText::plain($q->body, 90) ?: 'Picture question'), 'topic' => $q->topic ?? '-', 'type' => Questions::TYPES[$q->type], 'answers' => count($answers[$q->id] ?? []),
                'right' => $p === null ? '-' : number_format($p * 100, 1).'%', 'split' => $d === null ? '-' : number_format($d, 2), 'advice' => $advice, '_unit' => $hq, '_id' => $q->id];
        })->all();
    }

    public function page(Request $r)
    {
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS)]);
        $result = $this->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }
        $imports = DB::table('question_imports as i')->join('catalog as l', 'l.id', 'i.level')->join('catalog as s', 's.id', 'i.subject')->join('users as u', 'u.id', 'i.officer')->where('i.scope', 'central')->when(! Content::reviews(), fn ($q) => $q->where('i.officer', auth()->id()))
            ->orderByDesc('i.id')->limit(50)->get(['i.*', 'l.name as level_name', 's.name as subject_name', 'u.name as by']);

        return view('content.statistics', ['d' => $this, 'f' => $this->filters($r), 'pairs' => $this->pairs, 'result' => $result, 'imports' => $imports, 'canExport' => app(Registry::class)->units(auth()->user(), 'reports.export')->where('units.id', Content::hq())->exists()]);
    }
}
