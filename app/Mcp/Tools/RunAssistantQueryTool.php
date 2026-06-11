<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
#[Description('Runs a single read-only SQL SELECT query against the business dataset (customers, orders, products, payments and related tables) and returns the matching rows as JSON. Use the "database-schema" resource to discover available tables and columns. Authentication tables are not accessible.')]
class RunAssistantQueryTool extends Tool
{
    /**
     * SQL keywords that must never appear in a query.
     *
     * @var list<string>
     */
    protected array $forbiddenKeywords = [
        'insert', 'update', 'delete', 'drop', 'alter', 'create', 'truncate',
        'replace', 'grant', 'revoke', 'rename', 'merge', 'call', 'lock',
        'into', 'outfile', 'dumpfile', 'load_file', 'load', 'set', 'use',
        'information_schema', 'mysql', 'performance_schema', 'sys',
    ];

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'query' => ['required', 'string', 'max:4000'],
        ], [
            'query.required' => 'Provide a SQL SELECT query. For example: SELECT status, COUNT(*) FROM orders GROUP BY status.',
        ]);

        $sql = $request->string('query')->trim()->toString();

        if ($error = $this->guard($sql)) {
            return Response::error($error);
        }

        [$cappedSql, $capApplied] = $this->withRowLimit($sql);

        try {
            $rows = DB::connection(Config::string('assistant.connection'))->select($cappedSql);
        } catch (Throwable $e) {
            return Response::error('Query failed: '.$e->getMessage());
        }

        if ($rows === []) {
            return Response::text('The query ran successfully but returned no rows.');
        }

        $cap = Config::integer('assistant.max_rows');
        $truncated = $capApplied && count($rows) > $cap;

        if ($truncated) {
            $rows = array_slice($rows, 0, $cap);
        }

        return Response::structured([
            'row_count' => count($rows),
            'truncated' => $truncated,
            'rows' => $rows,
        ]);
    }

    /**
     * Validate the query against every guardrail. Returns an error message,
     * or null when the query is safe to execute.
     */
    protected function guard(string $sql): ?string
    {
        $normalized = strtolower($sql);
        $stripped = rtrim($sql, "; \n\r\t");

        if (str_contains($stripped, ';')) {
            return 'Only a single SQL statement may be executed. Remove any additional statements.';
        }

        if (! preg_match('/^\s*(select|with)\b/i', $normalized)) {
            return 'Only read-only SELECT (or WITH ... SELECT) queries are permitted.';
        }

        foreach ($this->forbiddenKeywords as $keyword) {
            if (preg_match('/\b'.preg_quote($keyword, '/').'\b/i', $normalized)) {
                return "The keyword \"{$keyword}\" is not allowed. Only read-only SELECT queries against the business tables are permitted.";
            }
        }

        foreach (Config::array('assistant.blocked_column_patterns') as $pattern) {
            if (! is_string($pattern)) {
                continue;
            }

            if (str_contains($normalized, strtolower($pattern))) {
                return 'This query references restricted data and cannot be run. Credentials and security columns are never accessible.';
            }
        }

        if ($table = $this->firstDisallowedTable($normalized)) {
            $allowed = implode(', ', array_keys(Config::array('assistant.tables')));

            return "The table \"{$table}\" is not available. You may only query: {$allowed}.";
        }

        return null;
    }

    /**
     * Find the first referenced table that is not on the allowlist, if any.
     */
    protected function firstDisallowedTable(string $normalizedSql): ?string
    {
        $allowed = array_keys(Config::array('assistant.tables'));

        preg_match_all('/\b(?:from|join)\s+`?([a-z0-9_]+)`?/i', $normalizedSql, $matches);

        foreach (array_unique($matches[1]) as $table) {
            if (! in_array($table, $allowed, true)) {
                return $table;
            }
        }

        return null;
    }

    /**
     * Wrap the query so a hard row cap is always enforced, unless the caller
     * supplied their own LIMIT clause. When we apply the cap, we fetch one row
     * beyond it so the caller can detect (and signal) a truncated result set.
     *
     * @return array{0: string, 1: bool} The SQL to run and whether our cap was applied.
     */
    protected function withRowLimit(string $sql): array
    {
        $sql = rtrim($sql, "; \n\r\t");

        if (preg_match('/\blimit\b/i', $sql)) {
            return [$sql, false];
        }

        return [$sql.' LIMIT '.(Config::integer('assistant.max_rows') + 1), true];
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()
                ->description('A single read-only SQL SELECT statement against the business tables. Joins, aggregates and CTEs are supported. Do not include a trailing semicolon or multiple statements.')
                ->required(),
        ];
    }

    /**
     * Get the tool's output schema.
     *
     * @return array<string, Type>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'row_count' => $schema->integer()
                ->description('Number of rows returned by the query.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when the result hit the server row cap; add your own LIMIT or a tighter WHERE clause to see the rest.')
                ->required(),
            'rows' => $schema->array()
                ->description('The matching rows, shaped by the columns the query selected.')
                ->required(),
        ];
    }
}
