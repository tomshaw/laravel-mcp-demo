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
#[Description('Reports outstanding balances per customer: total billed (order line revenue) minus total paid. Use this to find the gap between orders placed and payments received and surface customers who owe the most.')]
class AccountsReceivableTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'min_balance' => ['nullable', 'numeric'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $minBalance = $request->float('min_balance');

        $billed = $this->assistant()
            ->table('orders')
            ->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->groupBy('orders.customer_id')
            ->select('orders.customer_id')
            ->selectRaw('SUM('.$this->revenueExpression().') as billed');

        $paid = $this->assistant()
            ->table('payments')
            ->groupBy('customer_id')
            ->select('customer_id')
            ->selectRaw('SUM(amount) as paid');

        $query = $this->assistant()
            ->table('customers')
            ->leftJoinSub($billed, 'b', 'b.customer_id', '=', 'customers.id')
            ->leftJoinSub($paid, 'p', 'p.customer_id', '=', 'customers.id')
            ->select([
                'customers.id',
                'customers.customer_name',
                'customers.country',
                'customers.credit_limit',
                $this->assistant()->raw('ROUND(COALESCE(b.billed, 0), 2) as total_billed'),
                $this->assistant()->raw('ROUND(COALESCE(p.paid, 0), 2) as total_paid'),
                $this->assistant()->raw('ROUND(COALESCE(b.billed, 0) - COALESCE(p.paid, 0), 2) as balance'),
            ])
            ->having('balance', '>', $minBalance)
            ->orderByDesc('balance');

        [$rows, $truncated] = $this->paginate($query, $this->clampLimit($request->integer('limit'), 50));

        if ($rows->isEmpty()) {
            return Response::text('No customers have an outstanding balance above the requested threshold.');
        }

        return Response::structured([
            'min_balance' => $minBalance,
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
            'min_balance' => $schema->number()
                ->default(0)
                ->description('Only return customers whose outstanding balance exceeds this amount.'),
            'limit' => $schema->integer()
                ->default(50)
                ->description('Maximum number of customers to return.'),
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
            'min_balance' => $schema->number()
                ->description('The minimum balance threshold applied.')
                ->required(),
            'row_count' => $schema->integer()
                ->description('Number of customer rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more customers owed above the threshold than were returned; raise the limit to see more.')
                ->required(),
            'rows' => $schema->array()
                ->description('Customers with id, customer_name, country, credit_limit, total_billed, total_paid and balance, ordered by balance descending.')
                ->required(),
        ];
    }
}
