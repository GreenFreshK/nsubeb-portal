<?php

namespace App\Reports;

use Carbon\CarbonImmutable;

/**
 * Phase 3B reporting core. One immutable result feeds the screen and every export format, so the rows, totals,
 * filters and fingerprint shown on screen are exactly the ones written to PDF, Excel and CSV.
 *
 * The fingerprint covers the data (key, columns, rows, totals, filters) and not the time, so the same selection on
 * the same data always has the same fingerprint, on screen and in every file. Charts, presets and queued exports
 * can later be added as consumers of this object without changing it.
 */
final class ReportResult
{
    /**
     * @param  array<string, array{label: string, type: string}>  $columns  type: text, int, date, status
     * @param  list<array<string, mixed>>  $rows  keyed by column key; extra keys (prefixed _) are for the screen only
     * @param  array<string, int|float|string>  $totals  keyed by column key
     * @param  array<string, string>  $filters  label => display value
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $totals,
        public readonly array $filters,
        public readonly string $scope,
        public readonly CarbonImmutable $generatedAt,
        public readonly string $generatedBy,
        public readonly ?string $onBehalfOf,
        public readonly string $fingerprint,
    ) {}

    public static function make(string $key, string $title, array $columns, array $rows, array $totals, array $filters, string $scope): self
    {
        $data = array_map(fn ($row) => array_intersect_key($row, $columns), $rows);
        $hash = strtoupper(substr(hash('sha256', json_encode([$key, $columns, $data, $totals, $filters], JSON_UNESCAPED_UNICODE)), 0, 16));
        $actor = \App\Impersonation::active() ? \App\Models\User::find(\App\Impersonation::actorId()) : auth()->user();
        $target = \App\Impersonation::active() ? auth()->user()->name : null;

        return new self($key, $title, $columns, $rows, $totals, $filters, $scope, CarbonImmutable::now('Africa/Lagos'), $actor?->name ?? 'System', $target, implode('-', str_split($hash, 4)));
    }

    /** Data rows as plain values in column order, for the exporters. */
    public function matrix(): array
    {
        return array_map(fn ($row) => array_map(fn ($k) => $row[$k] ?? null, array_keys($this->columns)), $this->rows);
    }

    public function stamp(): string
    {
        return $this->generatedAt->format('d M Y, H:i').' (Africa/Lagos)';
    }

    public function by(): string
    {
        return $this->generatedBy.($this->onBehalfOf ? ' on behalf of '.$this->onBehalfOf : '');
    }
}
