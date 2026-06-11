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
#[Description('Returns a financial overview for a single customer: credit limit, total billed (sum of their order line revenue), total paid, outstanding balance and their most recent orders. Use search-customers first to find the customer id.')]
class CustomerOverviewTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'customer_id' => ['required', 'integer'],
        ], [
            'customer_id.required' => 'Provide the customer id to summarise. Use search-customers to find it.',
        ]);

        $customerId = $request->integer('customer_id');

        $customer = $this->assistant()
            ->table('customers')
            ->select(['id', 'customer_name', 'city', 'country', 'credit_limit', 'sales_rep_employee_id'])
            ->find($customerId);

        if ($customer === null) {
            return Response::error("No customer found with id {$customerId}.");
        }

        $billed = (float) $this->assistant()
            ->table('orders')
            ->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->where('orders.customer_id', $customerId)
            ->sum($this->assistant()->raw($this->revenueExpression()));

        $paid = (float) $this->assistant()
            ->table('payments')
            ->where('customer_id', $customerId)
            ->sum('amount');

        $orderCount = $this->assistant()
            ->table('orders')
            ->where('customer_id', $customerId)
            ->count();

        $recentOrders = $this->assistant()
            ->table('orders')
            ->leftJoin('order_details', 'order_details.order_id', '=', 'orders.id')
            ->where('orders.customer_id', $customerId)
            ->groupBy('orders.id', 'orders.order_date', 'orders.status')
            ->orderByDesc('orders.order_date')
            ->limit(5)
            ->get([
                'orders.id',
                'orders.order_date',
                'orders.status',
                $this->assistant()->raw('COALESCE(SUM('.$this->revenueExpression().'), 0) as order_total'),
            ]);

        return Response::structured([
            'customer' => $customer,
            'order_count' => $orderCount,
            'total_billed' => round($billed, 2),
            'total_paid' => round($paid, 2),
            'outstanding_balance' => round($billed - $paid, 2),
            'recent_orders' => $recentOrders,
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
            'customer_id' => $schema->integer()
                ->description('The id of the customer to summarise (customers.id).')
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
            'customer' => $schema->object()
                ->description('The customer record: id, customer_name, city, country, credit_limit and sales_rep_employee_id.')
                ->required(),
            'order_count' => $schema->integer()
                ->description('Total number of orders the customer has placed.')
                ->required(),
            'total_billed' => $schema->number()
                ->description('Sum of the customer\'s order line revenue, in USD.')
                ->required(),
            'total_paid' => $schema->number()
                ->description('Sum of payments received from the customer, in USD.')
                ->required(),
            'outstanding_balance' => $schema->number()
                ->description('total_billed minus total_paid, in USD.')
                ->required(),
            'recent_orders' => $schema->array()
                ->description('Up to five most recent orders with id, order_date, status and order_total.')
                ->required(),
        ];
    }
}
