<?php

namespace App\Reports;

use Illuminate\Http\Request;

/**
 * A report definition: key, title, permission, filters, columns and a scoped query. Definitions never decide
 * scope by role name; every query is limited by Registry::units for the definition's view permission.
 */
abstract class Definition
{
    /** Stable key, used in audit and file names. */
    abstract public function key(): string;

    abstract public function title(): string;

    /** Permission needed to see the report on screen. Exporting also needs reports.export over the same units. */
    abstract public function permission(): string;

    /** Validated filter values from the request. */
    abstract public function filters(Request $r): array;

    /** Human-readable filter labels and values, printed on every output. */
    abstract public function describe(array $filters): array;

    /** @return array<string, array{label: string, type: string}> */
    abstract public function columns(): array;

    /** Rows in scope for the filters. Each row carries _unit (the unit it belongs to) for the export check. */
    abstract public function rows(array $filters): array;

    /** Column keys summed in the totals row. */
    public function totals(): array
    {
        return [];
    }

    public function scope(): string
    {
        return 'Your jurisdiction';
    }

    public function result(Request $r): ReportResult
    {
        $f = $this->filters($r);
        $rows = $this->rows($f);
        abort_if(count($rows) > Reports::MAX_ROWS, 422, 'Narrow the filters to at most '.Reports::MAX_ROWS.' records.');
        $totals = [];
        foreach ($this->totals() as $k) {
            $totals[$k] = array_sum(array_map(fn ($row) => (int) ($row[$k] ?? 0), $rows));
        }

        return ReportResult::make($this->key(), $this->title(), $this->columns(), $rows, $totals, $this->describe($f), $this->scope());
    }
}
