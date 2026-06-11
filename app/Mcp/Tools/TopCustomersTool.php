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
#[Description('Ranks the highest-value customers by total revenue or number of orders, optionally within an order-date range. Returns each customer with their country and totals.')]
class TopCustomersTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'metric' => ['nullable', 'string', 'in:revenue,orders'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'metric.in' => 'Invalid metric. Choose "revenue" or "orders".',
        ]);

        $metric = $request->string('metric', 'revenue')->toString();

        $query = $this->assistant()
            ->table('orders')
            ->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->groupBy('customers.id', 'customers.customer_name', 'customers.country')
            ->select([
                'customers.id',
                'customers.customer_name',
                'customers.country',
                $this->assistant()->raw('SUM('.$this->revenueExpression().') as revenue'),
                $this->assistant()->raw('COUNT(DISTINCT orders.id) as order_count'),
            ]);

        $this->applyDateRange($query, 'orders.order_date', $request->date('start_date')?->toDateString(), $request->date('end_date')?->toDateString());

        $query->orderByDesc($metric === 'orders' ? 'order_count' : 'revenue');

        [$rows, $truncated] = $this->paginate($query, $this->clampLimit($request->integer('limit'), 10));

        if ($rows->isEmpty()) {
            return Response::text('No customer revenue found for the requested period.');
        }

        return Response::structured([
            'metric' => $metric,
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
            'metric' => $schema->string()
                ->enum(['revenue', 'orders'])
                ->description('Rank by total revenue or number of orders. Defaults to revenue.')
                ->default('revenue'),
            'start_date' => $schema->string()
                ->description('Optional inclusive start date (YYYY-MM-DD) on the order date.'),
            'end_date' => $schema->string()
                ->description('Optional inclusive end date (YYYY-MM-DD) on the order date.'),
            'limit' => $schema->integer()
                ->default(10)
                ->description('How many customers to return.'),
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
            'metric' => $schema->string()
                ->description('The ranking metric used: "revenue" or "orders".')
                ->required(),
            'row_count' => $schema->integer()
                ->description('Number of customer rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more customers ranked than were returned; raise the limit to see more.')
                ->required(),
            'rows' => $schema->array()
                ->description('Ranked customers with id, customer_name, country, revenue and order_count.')
                ->required(),
        ];
    }
}
