<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\RevenueInsightsPrompt;
use App\Mcp\Resources\DatabaseSchemaResource;
use App\Mcp\Tools\AccountsReceivableTool;
use App\Mcp\Tools\CustomerOverviewTool;
use App\Mcp\Tools\ListOrdersTool;
use App\Mcp\Tools\RevenueReportTool;
use App\Mcp\Tools\RunAssistantQueryTool;
use App\Mcp\Tools\SearchCustomersTool;
use App\Mcp\Tools\TopCustomersTool;
use App\Mcp\Tools\TopProductsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Assistant')]
#[Version('0.1.0')]
#[Instructions(<<<'INSTRUCTIONS'
    This server exposes a read-only sales dataset for ad-hoc querying and insight generation.

    Workflow:
    1. Read the "database-schema" resource first to learn which tables and columns exist and what they mean.
    2. Compose read-only SQL SELECT statements and run them with the "run-assistant-query" tool.
    3. Build up your analysis one query at a time.

    Only the business tables described in the schema resource are accessible. Authentication data,
    credentials, sessions and framework tables are not available and any attempt to read them will be
    rejected. Write operations (INSERT/UPDATE/DELETE/DDL) are not permitted.
    INSTRUCTIONS)]
class AssistantServer extends Server
{
    protected array $tools = [
        RevenueReportTool::class,
        TopProductsTool::class,
        TopCustomersTool::class,
        SearchCustomersTool::class,
        CustomerOverviewTool::class,
        ListOrdersTool::class,
        AccountsReceivableTool::class,
        RunAssistantQueryTool::class,
    ];

    protected array $resources = [
        DatabaseSchemaResource::class,
    ];

    protected array $prompts = [
        RevenueInsightsPrompt::class,
    ];
}
