<?php

namespace App\Reports;

use App\Registry;
use Illuminate\Http\Request;

/** Shows an AreaReport: filters, chart, table with links down, and the same result as PDF, Excel and CSV. */
class Screen
{
    public static function show(AreaReport $d, Request $r, array $more = [])
    {
        abort_unless(app(Registry::class)->units(auth()->user(), $d->permission())->exists(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS)]);
        $f = $d->filters($r);
        $result = $d->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }

        return view('reports.screen', ['d' => $d, 'f' => $f, 'result' => $result, 'schools' => $d->schools(), 'terms' => AreaReport::terms(), 'canExport' => Reports::canExport(), 'overall' => $result->totals ? $d->overall($result->totals) : []] + $more + ['crumbs' => [], 'note' => null, 'tabs' => []]);
    }

    /**
     * Horizontal bars, one for each row, as SVG. Colours are classes, so both themes work; every bar has its figures in
     * words for a pointer, a keyboard and a screen reader, and the table below holds the same numbers.
     */
    public static function bars(Definition $d, array $rows, int $left = 250): string
    {
        $rows = array_slice($rows, 0, 30);
        $series = $d->series();
        $bars = array_map(fn ($row) => $d->bar($row), $rows);
        $most = $d->percent() ? 100 : max(1, ...array_map('array_sum', $bars ?: [[1]]));
        [$w, $step, $thick] = [1000, 34, 20];
        $letters = intdiv($left, 8) + 1;
        $n = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        $h = count($rows) * $step + 8;
        $out = '<svg viewBox="0 0 '.$w.' '.$h.'" class="bars" role="img" aria-label="'.e($d->title()).'">';
        foreach ($rows as $i => $row) {
            $y = $i * $step + 8;
            $name = mb_strlen($row['name']) > $letters ? mb_substr($row['name'], 0, $letters - 1).'…' : $row['name'];
            $out .= '<text x="'.($left - 12).'" y="'.($y + 15).'" text-anchor="end" class="bars-name">'.e($name).'</text><rect x="'.$left.'" y="'.$y.'" width="'.($w - $left - 70).'" height="'.$thick.'" rx="4" class="bars-track"/>';
            $x = $left;
            $words = implode('|', array_map(fn ($k) => $series[$k][0].': '.($d->percent() ? $n($bars[$i][$k]).'%' : number_format($bars[$i][$k])), array_keys($series)));
            foreach ($bars[$i] as $k => $v) {
                $len = ($w - $left - 70) * min($v, $most) / $most;
                if ($len > 0.5) {
                    $out .= '<rect x="'.$n($x).'" y="'.$y.'" width="'.$n(max(1, $len - 2)).'" height="'.$thick.'" rx="4" class="ch-mark bars-'.$series[$k][1].'" tabindex="0" data-tip="'.e($row['name'].'|'.$words).'"/>';
                }
                $x += $len;
            }
            $end = $d->percent() ? $n(array_sum($bars[$i])).'%' : number_format(array_sum($bars[$i]));
            $out .= '<text x="'.($w - 60).'" y="'.($y + 15).'" class="bars-value">'.$end.'</text>';
        }

        return $out.'</svg>';
    }
}
