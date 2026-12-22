<?php

namespace App\Reports;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Enrolment over the sessions (owner request, 19 December 2026): this session against the last one, or the last 5, 10
 * or all sessions, for the same state, local government, ward or school as the enrolment pages. Every figure comes from
 * EnrolmentReport, so a session shows the same numbers here as on its own page.
 */
class EnrolmentTrend extends Definition
{
    const RANGES = ['2' => 'This session and the last', '5' => 'Last 5 sessions', '10' => 'Last 10 sessions', 'all' => 'All sessions'];

    // Each session is counted on its own, so "all" stops somewhere.
    const LIMIT = 30;

    const TABLES = ['sessions' => 'Session by session', 'areas' => 'This session and the last'];

    private string $table = 'sessions';

    private ?array $data = null;

    public function only(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    public function key(): string
    {
        return 'enrolment-trend-'.$this->table;
    }

    public function title(): string
    {
        return $this->table === 'areas' && $this->data ? 'This session and the last, by '.$this->data['by'] : self::TABLES[$this->table];
    }

    public function permission(): string
    {
        return 'reports.export';
    }

    public function filters(Request $r): array
    {
        $last = $r->validate(['last' => 'nullable|in:'.implode(',', array_keys(self::RANGES))])['last'] ?? '5';

        return (new EnrolmentReport)->filters($r) + ['last' => (string) $last];
    }

    public function describe(array $f): array
    {
        return (new EnrolmentReport)->describe($f) + ['Period' => self::RANGES[$f['last']]];
    }

    /** The sessions up to the chosen one, oldest first, with their figures; and the last two compared by area. */
    public function data(array $f): array
    {
        if ($this->data) {
            return $this->data;
        }
        $name = DB::table('catalog')->where('id', $f['session'])->value('name');
        $sessions = EnrolmentReport::sessions()->filter(fn ($s) => $s->name <= $name)->sortByDesc('name')->take($f['last'] === 'all' ? self::LIMIT : (int) $f['last'])->sortBy('name')->values();
        $rows = [];
        $areas = [];
        $by = '';
        foreach ($sessions as $i => $s) {
            $report = new EnrolmentReport;
            $g = ['session' => (int) $s->id] + $f;
            $n = $report->figures($g);
            $before = $rows ? end($rows)['total'] : null;
            $rows[] = ['name' => $s->name, 'id' => (int) $s->id, 'change' => $before === null ? null : $n['total'] - $before, 'percent' => self::percent($before, $n['total'])] + $n;
            if ($i >= count($sessions) - 2) {
                $by = $report->data($g)['by'];
                $areas[] = collect($report->areas($g))->keyBy('_key');
            }
        }
        $compare = [];
        if (count($areas) === 2) {
            [$old, $new] = $areas;
            foreach ($new->keys()->concat($old->keys())->unique() as $area) {
                [$was, $is] = [$old[$area]['total'] ?? 0, $new[$area]['total'] ?? 0];
                $compare[] = ['name' => ($new[$area] ?? $old[$area])['name'], 'was' => $was, 'is' => $is, 'total' => $was + $is, 'change' => $is - $was, 'percent' => self::percent($was, $is), '_unit' => ($new[$area] ?? $old[$area])['_unit']];
            }
        }
        $home = (new EnrolmentReport)->data($f)['home'];

        return $this->data = ['rows' => $rows, 'areas' => $compare, 'by' => $by, 'home' => $home];
    }

    /** How much more or less, in percent. Nothing can be said about a start from zero. */
    public static function percent(?int $was, int $is): string
    {
        return $was ? ($is >= $was ? '+' : '-').number_format(abs($is - $was) * 100 / $was, 1).'%' : '-';
    }

    public static function signed(?int $n): string
    {
        return $n === null ? '-' : ($n > 0 ? '+' : '').number_format($n);
    }

    public function columns(): array
    {
        $text = fn ($l) => ['label' => $l, 'type' => 'text'];
        $int = fn ($l) => ['label' => $l, 'type' => 'int'];

        return $this->table === 'sessions'
            ? ['name' => $text('Session'), 'total' => $int('Learners'), 'more' => $text('Change'), 'percent' => $text('Change %'), 'male' => $int('Male'), 'female' => $int('Female'), 'orphans' => $int('Orphans'), 'repeaters' => $int('Repeaters'), 'dropouts' => $int('Dropouts')]
            : ['name' => $text(ucfirst($this->data['by'] ?? 'area')), 'was' => $int($this->between()[0]), 'is' => $int($this->between()[1]), 'more' => $text('Change'), 'percent' => $text('Change %')];
    }

    /** Names of the two sessions compared. */
    public function between(): array
    {
        $two = array_slice(array_column($this->data['rows'] ?? [], 'name'), -2);

        return count($two) === 2 ? $two : ['Last session', 'This session'];
    }

    public function totals(): array
    {
        return $this->table === 'areas' ? ['was', 'is'] : [];
    }

    public function rows(array $f): array
    {
        $d = $this->data($f);

        return array_map(fn ($row) => ['more' => self::signed($row['change']), '_unit' => $row['_unit'] ?? $d['home']] + $row, $this->table === 'sessions' ? array_reverse($d['rows']) : $d['areas']);
    }

    public function result(Request $r): ReportResult
    {
        $this->data($this->filters($r));

        return parent::result($r);
    }
}
