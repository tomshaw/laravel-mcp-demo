<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithAssistantDatabase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsIdempotent]
#[Description('Lists orders with their status, dates, customer and computed order total, optionally filtered by status, customer or order-date range. Use this for operational order lookups rather than raw SQL.')]
class ListOrdersTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Valid order statuses.
     *
     * @var list<string>
     */
    protected array $statuses = [
        'In Process', 'Shipped', 'On Hold', 'Disputed', 'Resolved', 'Cancelled',
    ];

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', $this->statuses)],
            'customer_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'status.in' => 'Invalid status. Choose one of: '.implode(', ', $this->statuses).'.',
        ]);

        $query = $this->assistant()
            ->table('orders')
            ->leftJoin('order_details', 'order_details.order_id', '=', 'orders.id')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->groupBy('orders.id', 'orders.order_date', 'orders.required_date', 'orders.shipped_date', 'orders.status', 'customers.customer_name')
            ->orderByDesc('orders.order_date')
            ->select([
                'orders.id',
                'orders.order_date',
                'orders.required_date',
                'orders.shipped_date',
                'orders.status',
                'customers.customer_name',
                $this->assistant()->raw('COALESCE(SUM('.$this->revenueExpression().'), 0) as order_total'),
            ]);

        if (! empty($validated['status'])) {
            $query->where('orders.status', $validated['status']);
        }

        if (! empty($validated['customer_id'])) {
            $query->where('orders.customer_id', $validated['customer_id']);
        }

        $this->applyDateRange($query, 'orders.order_date', $request->date('start_date')?->toDateString(), $request->date('end_date')?->toDateString());

        [$rows, $truncated] = $this->paginate($query, $this->clampLimit($request->integer('limit'), 50));

        if ($rows->isEmpty()) {
            return Response::text('No orders matched the given filters.');
        }

        return Response::structured([
            'row_count' => $rows->count(),
            'truncated' => $truncated,
            'rows' => $rows,
        ]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()
                ->enum($this->statuses)
                ->description('Filter to orders with this status.'),
            'customer_id' => $schema->integer()
                ->description('Filter to orders placed by this customer (customers.id).'),
            'start_date' => $schema->string()
                ->description('Optional inclusive start date (YYYY-MM-DD) on the order date.'),
            'end_date' => $schema->string()
                ->description('Optional inclusive end date (YYYY-MM-DD) on the order date.'),
            'limit' => $schema->integer()
                ->default(50)
                ->description('Maximum number of orders to return.'),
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
                ->description('Number of order rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more orders matched than were returned; narrow the filters or lower the date range to see the rest.')
                ->required(),
            'rows' => $schema->array()
                ->description('Matching order rows, each with id, dates, status, customer_name and order_total.')
                ->required(),
        ];
    }
}
