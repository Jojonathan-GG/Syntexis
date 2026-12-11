<?php

namespace App\Services\Directives;

use App\Services\A2ui\Data\Numbers;
use Illuminate\Support\Collection;

/**
 * Totals and per-segment aggregates over one shared sample, so every number a
 * directive cites comes from the same population the UI visualises.
 */
final class SegmentStats
{
    /**
     * @var array{rows: int, revenue: float, profit: float, units: float, margin: ?float}|null
     */
    private ?array $total = null;

    /**
     * @var array<string, array<string, array{rows: int, revenue: float, profit: float, units: float, margin: ?float, revenue_share: float, unit_share: float}>>
     */
    private array $segments = [];

    /**
     * @param  array<string, mixed>  $roles
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function __construct(
        private readonly array $roles,
        private readonly Collection $rows,
    ) {}

    /**
     * @param  array<string, mixed>  $roles
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function for(array $roles, Collection $rows): self
    {
        return new self($roles, $rows);
    }

    /**
     * @return array{rows: int, revenue: float, profit: float, units: float, margin: ?float}
     */
    public function total(): array
    {
        return $this->total ??= $this->aggregate($this->rows);
    }

    /**
     * @return array<string, array{rows: int, revenue: float, profit: float, units: float, margin: ?float, revenue_share: float, unit_share: float}>
     */
    public function segments(string $dimension): array
    {
        return $this->segments[$dimension] ??= $this->groupBy($dimension);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        return $this->rows;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{rows: int, revenue: float, profit: float, units: float, margin: ?float}
     */
    private function aggregate(Collection $rows): array
    {
        $revenue = 0.0;
        $profit = 0.0;
        $units = 0.0;

        foreach ($rows as $row) {
            $revenue += $this->measure($row, 'revenue');
            $profit += $this->measure($row, 'profit');
            $units += $this->measure($row, 'quantity');
        }

        return [
            'rows' => $rows->count(),
            'revenue' => $revenue,
            'profit' => $profit,
            'units' => $units,
            'margin' => $revenue > 0.0 ? $profit / $revenue : null,
        ];
    }

    /**
     * @return array<string, array{rows: int, revenue: float, profit: float, units: float, margin: ?float, revenue_share: float, unit_share: float}>
     */
    private function groupBy(string $dimension): array
    {
        $groups = [];

        foreach ($this->rows as $row) {
            $value = $this->dimensionValue($row, $dimension);

            if ($value !== null) {
                $groups[$value][] = $row;
            }
        }

        $total = $this->total();
        $segments = [];

        foreach ($groups as $value => $groupRows) {
            $stats = $this->aggregate(collect($groupRows));
            $stats['revenue_share'] = $total['revenue'] > 0.0 ? $stats['revenue'] / $total['revenue'] : 0.0;
            $stats['unit_share'] = $total['units'] > 0.0 ? $stats['units'] / $total['units'] : 0.0;

            $segments[(string) $value] = $stats;
        }

        return $segments;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function measure(array $row, string $role): float
    {
        $column = $this->roles[$role] ?? null;

        if (! is_string($column) || $column === '') {
            return 0.0;
        }

        return (float) (Numbers::toFloatOrNull($row[$column] ?? null) ?? 0.0);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function dimensionValue(array $row, string $dimension): ?string
    {
        $value = $row[$dimension] ?? null;

        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
