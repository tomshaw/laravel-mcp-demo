<?php

use App\Mcp\Resources\DatabaseSchemaResource;
use App\Mcp\Servers\AssistantServer;
use App\Mcp\Tools\AccountsReceivableTool;
use App\Mcp\Tools\CustomerOverviewTool;
use App\Mcp\Tools\ListOrdersTool;
use App\Mcp\Tools\RevenueReportTool;
use App\Mcp\Tools\RunAssistantQueryTool;
use App\Mcp\Tools\SearchCustomersTool;
use App\Mcp\Tools\TopCustomersTool;
use App\Mcp\Tools\TopProductsTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

beforeEach(function () {
    // Run the assistant tool against the test database instead of the
    // dedicated read-only connection, which does not exist in CI.
    config(['assistant.connection' => config('database.default')]);
});

it('returns rows for a valid query', function () {
    $this->seed();

    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => 'SELECT status, COUNT(*) as total FROM orders GROUP BY status',
    ]);

    $response->assertOk()
        ->assertHasNoErrors()
        ->assertSee('row_count');
});

it('returns parseable structured content from the raw query tool', function () {
    $this->seed();

    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => 'SELECT status, COUNT(*) as total FROM orders GROUP BY status',
    ]);

    $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
        $json->where('truncated', false)
            ->has('row_count')
            ->has('rows');
    });
});

it('flags a truncated result when the row cap is hit', function () {
    $this->seed();
    config(['assistant.max_rows' => 1]);

    $response = AssistantServer::tool(ListOrdersTool::class, []);

    $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
        $json->where('row_count', 1)
            ->where('truncated', true)
            ->has('rows', 1);
    });
});

it('does not flag truncation when every row fits', function () {
    $this->seed();

    $response = AssistantServer::tool(ListOrdersTool::class, [
        'status' => 'Cancelled',
        'limit' => 500,
    ]);

    $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
        $json->where('truncated', false)
            ->has('row_count')
            ->has('rows');
    });
});

it('reports revenue grouped by every supported dimension', function (string $groupBy) {
    $this->seed();

    $response = AssistantServer::tool(RevenueReportTool::class, ['group_by' => $groupBy]);

    $response->assertOk()->assertStructuredContent(function (AssertableJson $json) use ($groupBy) {
        $json->where('group_by', $groupBy)
            ->where('start_date', null)
            ->where('end_date', null)
            ->has('row_count')
            ->has('truncated')
            ->has('rows');
    });
})->with(['month', 'quarter', 'year', 'product_line', 'customer', 'sales_rep', 'office']);

it('declares nullable revenue-report date fields as nullable in its output schema', function () {
    // The client validates a tool's structuredContent against its advertised
    // outputSchema. revenue-report returns null start_date/end_date when no range
    // is given, so those fields MUST permit null or a strict client rejects the
    // whole response as "Tool execution failed".
    $properties = (new RevenueReportTool)->toArray()['outputSchema']['properties'];

    expect($properties['start_date']['type'])->toContain('null')
        ->and($properties['end_date']['type'])->toContain('null');
});

it('annotates every curated tool as read-only and idempotent', function (string $tool) {
    $reflection = new ReflectionClass($tool);

    expect($reflection->getAttributes(IsReadOnly::class))->not->toBeEmpty()
        ->and($reflection->getAttributes(IsIdempotent::class))->not->toBeEmpty();
})->with([
    AccountsReceivableTool::class,
    CustomerOverviewTool::class,
    ListOrdersTool::class,
    RevenueReportTool::class,
    RunAssistantQueryTool::class,
    SearchCustomersTool::class,
    TopCustomersTool::class,
    TopProductsTool::class,
]);

it('exposes an output schema for every curated tool', function (string $tool) {
    expect(method_exists($tool, 'outputSchema'))->toBeTrue();
})->with([
    AccountsReceivableTool::class,
    CustomerOverviewTool::class,
    ListOrdersTool::class,
    RevenueReportTool::class,
    RunAssistantQueryTool::class,
    SearchCustomersTool::class,
    TopCustomersTool::class,
    TopProductsTool::class,
]);

it('rejects queries against auth tables', function () {
    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => 'SELECT id, email FROM users',
    ]);

    $response->assertHasErrors();
});

it('never exposes password or credential columns', function (string $query) {
    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => $query,
    ]);

    $response->assertHasErrors();
})->with([
    'password column' => ['SELECT password FROM users'],
    'two factor secret' => ['SELECT two_factor_secret FROM users'],
    'remember token' => ['SELECT remember_token FROM users'],
    'passkey credential' => ['SELECT credential FROM passkeys'],
    'reset token' => ['SELECT token FROM password_reset_tokens'],
]);

it('rejects write and DDL statements', function (string $query) {
    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => $query,
    ]);

    $response->assertHasErrors();
})->with([
    'delete' => ['DELETE FROM orders'],
    'update' => ['UPDATE products SET buy_price = 0'],
    'insert' => ['INSERT INTO orders (status) VALUES (\'Shipped\')'],
    'drop' => ['DROP TABLE orders'],
    'non-select' => ['SHOW TABLES'],
]);

it('rejects stacked queries', function () {
    $response = AssistantServer::tool(RunAssistantQueryTool::class, [
        'query' => 'SELECT * FROM products; DROP TABLE products',
    ]);

    $response->assertHasErrors();
});

it('describes only the business tables in the schema resource', function () {
    $response = AssistantServer::resource(DatabaseSchemaResource::class);

    $response->assertOk()
        ->assertSee('customers')
        ->assertSee('orders')
        ->assertDontSee('users')
        ->assertDontSee('sessions')
        ->assertDontSee('passkeys')
        ->assertDontSee('password_reset_tokens');
});
