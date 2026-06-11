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
#[Description('Ranks the best-selling products by revenue or units sold, optionally within an order-date range. Returns each product with its product line and totals.')]
class TopProductsTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'metric' => ['nullable', 'string', 'in:revenue,quantity'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'metric.in' => 'Invalid metric. Choose "revenue" or "quantity".',
        ]);

        $metric = $request->string('metric', 'revenue')->toString();

        $query = $this->assistant()
            ->table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->join('product_lines', 'product_lines.id', '=', 'products.product_line_id')
            ->groupBy('products.id', 'products.product_name', 'product_lines.product_line')
            ->select([
                'products.id',
                'products.product_name',
                'product_lines.product_line',
                $this->assistant()->raw('SUM('.$this->revenueExpression().') as revenue'),
                $this->assistant()->raw('SUM(order_details.quantity_ordered) as quantity_sold'),
            ]);

        $this->applyDateRange($query, 'orders.order_date', $request->date('start_date')?->toDateString(), $request->date('end_date')?->toDateString());

        $query->orderByDesc($metric === 'quantity' ? 'quantity_sold' : 'revenue');

        [$rows, $truncated] = $this->paginate($query, $this->clampLimit($request->integer('limit'), 10));

        if ($rows->isEmpty()) {
            return Response::text('No product sales found for the requested period.');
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
                ->enum(['revenue', 'quantity'])
                ->description('Rank by total revenue or total units sold. Defaults to revenue.')
                ->default('revenue'),
            'start_date' => $schema->string()
                ->description('Optional inclusive start date (YYYY-MM-DD) on the order date.'),
            'end_date' => $schema->string()
                ->description('Optional inclusive end date (YYYY-MM-DD) on the order date.'),
            'limit' => $schema->integer()
                ->default(10)
                ->description('How many products to return.'),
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
                ->description('The ranking metric used: "revenue" or "quantity".')
                ->required(),
            'row_count' => $schema->integer()
                ->description('Number of product rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more products ranked than were returned; raise the limit to see more.')
                ->required(),
            'rows' => $schema->array()
                ->description('Ranked products with id, product_name, product_line, revenue and quantity_sold.')
                ->required(),
        ];
    }
}
