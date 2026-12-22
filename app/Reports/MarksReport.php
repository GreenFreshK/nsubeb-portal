<?php

namespace App\Reports;

use App\Marks;

/** Marks-entry completion of a term: a mark list is one subject of one class. Counted by Marks::progress. */
class MarksReport extends AreaReport
{
    public function key(): string
    {
        return 'marks-completion';
    }

    public function title(): string
    {
        return 'Marks entry completion';
    }

    public function permission(): string
    {
        return 'results.view';
    }

    public function about(): string
    {
        return 'A mark list is one subject of one class. It is complete when every learner who offers the subject has a mark, A or X in every column.';
    }

    protected function figures(): array
    {
        return ['lists' => 'Mark lists', 'complete' => 'Complete', 'partial' => 'Partly entered', 'none' => 'Not started', 'learners' => 'Learner subjects', 'done' => 'Learner subjects done'];
    }

    protected function derived(): array
    {
        return ['share' => ['Complete', fn ($r) => self::share($r['complete'], $r['lists'])]];
    }

    public function series(): array
    {
        return ['complete' => ['Complete', 'good'], 'partial' => ['Partly entered', 'mid'], 'none' => ['Not started', 'off']];
    }

    protected function measure($classes, object $term, array $f): array
    {
        return array_map(fn ($subjects) => array_map(fn ($p) => ['lists' => 1, 'complete' => (int) ($p['state'] === 'complete'), 'partial' => (int) ($p['state'] === 'partial'), 'none' => (int) ($p['state'] === 'none'), 'learners' => $p['learners'], 'done' => $p['done']], $subjects),
            Marks::progress($classes, $term));
    }
}
