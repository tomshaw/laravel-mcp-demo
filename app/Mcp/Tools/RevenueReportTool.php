<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithAssistantDatabase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[IsReadOnly]
#[IsIdempotent]
#[Description('Aggregates sales revenue (sum of quantity_ordered * price_each) across all orders, grouped by a time period or business dimension. Use this for revenue trends and leaderboards instead of writing raw SQL.')]
class RevenueReportTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Supported grouping dimensions.
     *
     * @var list<string>
     */
    protected array $dimensions = [
        'month', 'quarter', 'year', 'product_line', 'customer', 'sales_rep', 'office',
    ];

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'group_by' => ['required', 'string', 'in:'.implode(',', $this->dimensions)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ], [
            'group_by.required' => 'Specify how to group revenue. One of: '.implode(', ', $this->dimensions).'.',
            'group_by.in' => 'Invalid group_by. Choose one of: '.implode(', ', $this->dimensions).'.',
        ]);

        $groupBy = $request->string('group_by')->toString();
        $startDate = $request->date('start_date')?->toDateString();
        $endDate = $request->date('end_date')?->toDateString();

        $query = $this->assistant()
            ->table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->selectRaw('SUM('.$this->revenueExpression().') as revenue')
            ->selectRaw('COUNT(DISTINCT orders.id) as order_count');

        $this->applyDateRange($query, 'orders.order_date', $startDate, $endDate);

        [$label, $isTimePeriod] = $this->applyGrouping($query, $groupBy);

        $query->groupBy(DB::raw($label))
            ->orderBy(DB::raw($isTimePeriod ? 'period' : 'revenue'), $isTimePeriod ? 'asc' : 'desc');

        try {
            [$rows, $truncated] = $this->paginate($query, $this->maxRows());
        } catch (Throwable $e) {
            return Response::error('Revenue report failed: '.$e->getMessage());
        }

        if ($rows->isEmpty()) {
            return Response::text('No revenue found for the requested period.');
        }

        return Response::structured([
            'group_by' => $groupBy,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'row_count' => $rows->count(),
            'truncated' => $truncated,
            'rows' => $rows,
        ]);
    }

    /**
     * Apply the joins and grouping column for the chosen dimension. Returns the
     * group expression and whether the grouping is a time period.
     *
     * @return array{0: literal-string, 1: bool}
     */
    protected function applyGrouping(Builder $query, string $groupBy): array
    {
        if (in_array($groupBy, ['month', 'quarter', 'year'], true)) {
            $period = $this->periodExpression($groupBy, 'orders.order_date');
            $query->selectRaw("{$period} as period");

            return [$period, true];
        }

        return match ($groupBy) {
            'product_line' => [$this->groupByProductLine($query), false],
            'customer' => [$this->groupByColumn($query, 'customers', 'orders.customer_id', 'customers.customer_name'), false],
            'sales_rep' => [$this->groupBySalesRep($query), false],
            'office' => [$this->groupByOffice($query), false],
            default => throw new InvalidArgumentException("Unsupported group_by [{$groupBy}]."),
        };
    }

    /**
     * @return literal-string
     */
    protected function groupByProductLine(Builder $query): string
    {
        $query->join('products', 'products.id', '=', 'order_details.product_id')
            ->join('product_lines', 'product_lines.id', '=', 'products.product_line_id')
            ->addSelect('product_lines.product_line as group');

        return 'product_lines.product_line';
    }

    /**
     * @param  literal-string  $labelColumn
     * @return literal-string
     */
    protected function groupByColumn(Builder $query, string $table, string $foreignKey, string $labelColumn): string
    {
        $query->join($table, "{$table}.id", '=', $foreignKey)
            ->addSelect("{$labelColumn} as group");

        return $labelColumn;
    }

    /**
     * @return literal-string
     */
    protected function groupBySalesRep(Builder $query): string
    {
        $name = $this->assistant()->getDriverName() === 'sqlite'
            ? "employees.first_name || ' ' || employees.last_name"
            : "CONCAT(employees.first_name, ' ', employees.last_name)";

        $query->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->join('employees', 'employees.id', '=', 'customers.sales_rep_employee_id')
            ->selectRaw("{$name} as `group`");

        return $name;
    }

    /**
     * @return literal-string
     */
    protected function groupByOffice(Builder $query): string
    {
        $query->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->join('employees', 'employees.id', '=', 'customers.sales_rep_employee_id')
            ->join('offices', 'offices.id', '=', 'employees.office_id')
            ->addSelect('offices.city as group');

        return 'offices.city';
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group_by' => $schema->string()
                ->enum($this->dimensions)
                ->description('How to group revenue: a time period (month, quarter, year) or a dimension (product_line, customer, sales_rep, office).')
                ->required(),
            'start_date' => $schema->string()
                ->description('Optional inclusive start date (YYYY-MM-DD) filtering on the order date.'),
            'end_date' => $schema->string()
                ->description('Optional inclusive end date (YYYY-MM-DD) filtering on the order date.'),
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
            'group_by' => $schema->string()
                ->description('The dimension revenue was grouped by.')
                ->required(),
            'start_date' => $schema->string()
                ->nullable()
                ->description('The inclusive start date applied, or null.'),
            'end_date' => $schema->string()
                ->nullable()
                ->description('The inclusive end date applied, or null.'),
            'row_count' => $schema->integer()
                ->description('Number of grouped rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more groups existed than were returned; add a tighter date range to narrow the result.')
                ->required(),
            'rows' => $schema->array()
                ->description('Grouped rows, each with the period/group label, revenue and order_count.')
                ->required(),
        ];
    }
}
