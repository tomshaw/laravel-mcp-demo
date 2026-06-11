<?php

namespace App\Mcp\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Shared helpers for the curated assistant tools. Centralises connection
 * access, the hard row cap, the revenue calculation and driver-aware date
 * bucketing so every tool runs identically against the production MySQL
 * connection and the SQLite connection used by the test suite.
 */
trait InteractsWithAssistantDatabase
{
    /**
     * The read-only connection the assistant tools query against.
     */
    protected function assistant(): Connection
    {
        return DB::connection(Config::string('assistant.connection'));
    }

    /**
     * The hard cap applied to every result set.
     */
    protected function maxRows(): int
    {
        return Config::integer('assistant.max_rows');
    }

    /**
     * Clamp a caller-supplied limit to the configured maximum.
     */
    protected function clampLimit(?int $limit, int $default): int
    {
        $limit = $limit ?: $default;

        return max(1, min($limit, $this->maxRows()));
    }

    /**
     * Run the query for at most $limit rows, fetching one extra so callers can
     * tell the model whether the result set was truncated.
     *
     * @return array{0: Collection<int, \stdClass>, 1: bool}
     */
    protected function paginate(Builder $query, int $limit): array
    {
        $rows = $query->limit($limit + 1)->get();
        $truncated = $rows->count() > $limit;

        return [$rows->take($limit)->values(), $truncated];
    }

    /**
     * The SQL expression for revenue on a single order line.
     *
     * @return literal-string
     */
    protected function revenueExpression(): string
    {
        return 'order_details.quantity_ordered * order_details.price_each';
    }

    /**
     * A driver-aware SQL expression that buckets a date column into a period
     * label ("2004", "2004-03" or "2004-Q1"), so grouping works on both
     * MySQL and SQLite.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    protected function periodExpression(string $granularity, string $column): string
    {
        $sqlite = $this->assistant()->getDriverName() === 'sqlite';

        return match ($granularity) {
            'year' => $sqlite
                ? "strftime('%Y', {$column})"
                : "DATE_FORMAT({$column}, '%Y')",
            'quarter' => $sqlite
                ? "strftime('%Y', {$column}) || '-Q' || ((cast(strftime('%m', {$column}) as integer) + 2) / 3)"
                : "CONCAT(YEAR({$column}), '-Q', QUARTER({$column}))",
            default => $sqlite
                ? "strftime('%Y-%m', {$column})"
                : "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    /**
     * Constrain a query to an optional inclusive date range.
     */
    protected function applyDateRange(Builder $query, string $column, ?string $start, ?string $end): Builder
    {
        if ($start !== null) {
            $query->where($column, '>=', $start);
        }

        if ($end !== null) {
            $query->where($column, '<=', $end);
        }

        return $query;
    }
}
