<?php

namespace App\Reports;

use App\Impersonation;
use App\Ops;
use App\Standards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Customer service by topic: how many asked for help, how quickly the team answered and how visitors judged it. */
class SupportReport extends Definition
{
    public function key(): string
    {
        return 'customer-service';
    }

    public function title(): string
    {
        return 'Customer service report';
    }

    public function permission(): string
    {
        return 'support.manage';
    }

    public function filters(Request $r): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);

        return ['from' => $d['from'] ?? today()->subDays(29)->toDateString(), 'to' => $d['to'] ?? today()->toDateString()];
    }

    public function describe(array $f): array
    {
        return ['From' => date('j M Y', strtotime($f['from'])), 'To' => date('j M Y', strtotime($f['to']))];
    }

    public function scope(): string
    {
        return 'All visitors';
    }

    public function columns(): array
    {
        return ['name' => ['label' => 'Topic', 'type' => 'text'], 'asked' => ['label' => 'Requests', 'type' => 'int'], 'answered' => ['label' => 'By a person', 'type' => 'int'], 'assistant' => ['label' => 'By the assistant', 'type' => 'int'], 'unanswered' => ['label' => 'Not answered', 'type' => 'int'], 'finished' => ['label' => 'Finished', 'type' => 'int'],
            'reply' => ['label' => 'Usual first answer', 'type' => 'text'], 'rated' => ['label' => 'Judged', 'type' => 'int'], 'stars' => ['label' => 'Stars of 5', 'type' => 'text']];
    }

    public function totals(): array
    {
        return ['asked', 'answered', 'assistant', 'unanswered', 'finished', 'rated'];
    }

    public function series(): array
    {
        return ['answered' => ['By a person', 'good'], 'assistant' => ['By the assistant', 'main'], 'unanswered' => ['Not answered', 'off']];
    }

    public function percent(): bool
    {
        return false;
    }

    public function bar(array $row): array
    {
        return ['answered' => $row['answered'], 'assistant' => $row['assistant'], 'unanswered' => $row['unanswered']];
    }

    public function rows(array $f): array
    {
        $hq = Standards::hq();
        $bot = DB::table('support_questions')->distinct()->pluck('case_id', 'case_id');

        return DB::table('support_cases')->whereBetween('opened_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get()->groupBy(fn ($c) => $c->topic ?? 'No topic chosen')->sortByDesc(fn ($x) => $x->count())
            ->map(function ($cases, $topic) use ($hq, $bot) {
                $done = $cases->whereNotNull('first_reply_at');
                // The assistant dealt with a request when no person was asked for and none answered.
                $own = $cases->whereNull('first_reply_at')->whereNull('handed_at')->filter(fn ($c) => isset($bot[$c->id]))->count();
                $rated = $cases->whereNotNull('rating');

                return ['name' => $topic, 'asked' => $cases->count(), 'answered' => $done->count(), 'assistant' => $own, 'unanswered' => $cases->count() - $done->count() - $own, 'finished' => $cases->whereNotNull('closed_at')->count(),
                    'reply' => self::span($done->map(fn ($c) => strtotime($c->first_reply_at) - strtotime($c->handed_at ?? $c->opened_at))->median()), 'rated' => $rated->count(), 'stars' => $rated->count() ? number_format($rated->avg('rating'), 1) : '-', '_unit' => $hq];
            })->values()->all();
    }

    /** Seconds in words. The median is used, so one chat left overnight does not hide quick answers. */
    private static function span($s): string
    {
        return match (true) {
            $s === null => '-',
            $s < 60 => max(1, (int) $s).' sec',
            $s < 5400 => round($s / 60).' min',
            default => round($s / 3600, 1).' hours',
        };
    }

    public function page(Request $r)
    {
        abort_unless(Ops::can('support.manage'), 403);
        Impersonation::guard('support.manage');
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS)]);
        $f = $this->filters($r);
        $result = $this->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }

        return view('support.report', ['d' => $this, 'f' => $f, 'result' => $result, 'canExport' => Reports::canExport()]);
    }
}
