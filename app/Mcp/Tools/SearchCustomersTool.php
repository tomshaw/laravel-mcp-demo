<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\InteractsWithAssistantDatabase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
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
#[Description('Finds customers by partial name, country, city or sales rep. Returns matching customer records with their location, credit limit and account owner. Use this to look up customer ids for other tools.')]
class SearchCustomersTool extends Tool
{
    use InteractsWithAssistantDatabase;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response|ResponseFactory
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'sales_rep_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $this->assistant()
            ->table('customers')
            ->select([
                'id', 'customer_name', 'contact_first_name', 'contact_last_name',
                'city', 'state', 'country', 'credit_limit', 'sales_rep_employee_id',
            ]);

        $name = $request->string('name')->toString();
        $country = $request->string('country')->toString();
        $city = $request->string('city')->toString();
        $salesRepId = $request->integer('sales_rep_id');

        if ($name !== '') {
            $term = '%'.$name.'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('customer_name', 'like', $term)
                    ->orWhere('contact_first_name', 'like', $term)
                    ->orWhere('contact_last_name', 'like', $term);
            });
        }

        if ($country !== '') {
            $query->where('country', $country);
        }

        if ($city !== '') {
            $query->where('city', $city);
        }

        if ($salesRepId !== 0) {
            $query->where('sales_rep_employee_id', $salesRepId);
        }

        [$rows, $truncated] = $this->paginate(
            $query->orderBy('customer_name'),
            $this->clampLimit($request->integer('limit'), 50)
        );

        if ($rows->isEmpty()) {
            return Response::text('No customers matched the given filters.');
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
            'name' => $schema->string()
                ->description('Partial match against the customer name or primary contact name.'),
            'country' => $schema->string()
                ->description('Exact country to filter by, e.g. "France".'),
            'city' => $schema->string()
                ->description('Exact city to filter by.'),
            'sales_rep_id' => $schema->integer()
                ->description('Filter to customers owned by this sales rep (employees.id).'),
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
            'row_count' => $schema->integer()
                ->description('Number of customer rows returned.')
                ->required(),
            'truncated' => $schema->boolean()
                ->description('True when more customers matched than were returned; narrow the filters to see the rest.')
                ->required(),
            'rows' => $schema->array()
                ->description('Matching customer records with id, name, contact, location, credit_limit and sales_rep_employee_id.')
                ->required(),
        ];
    }
}
