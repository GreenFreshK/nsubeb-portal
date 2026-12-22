<?php

namespace App\Http;

use App\Ops;
use App\Reports\CompareReport;
use App\Reports\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** /compare: terms and sessions side by side (App\Reports\CompareReport), with PDF, Excel and CSV. */
class Comparison
{
    public function show(Request $r)
    {
        $units = Ops::units('intelligence.view');
        abort_if($units->isEmpty(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS)]);
        $d = new CompareReport;
        $result = $d->result($r);
        if ($r->filled('export')) {
            return Reports::export($result, $r->input('export'));
        }
        $f = $d->filters($r);

        return view('operations.compare', ['result' => $result, 'periods' => $d->periods(), 'choices' => CompareReport::choices(), 'units' => $units, 'f' => $f,
            'classifications' => DB::table('classifications')->where('active', 1)->orderBy('position')->get(), 'canExport' => Reports::canExport(),
            'query' => array_filter(['unit' => $f['unit'], 'periods' => $f['periods'], 'classification' => $f['classification'] ?? null,
                'measures' => count($f['measures']) === count(CompareReport::MEASURES) ? null : $f['measures']])]);
    }
}
