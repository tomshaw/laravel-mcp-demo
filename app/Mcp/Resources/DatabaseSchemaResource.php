<?php

namespace App\Mcp\Resources;

use Illuminate\Support\Facades\Config;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Resource;

#[Description('The described schema of the business dataset: the tables and columns available to the run-assistant-query tool, each with a plain-language description. Read this before composing a query. Only the tables listed here are queryable.')]
class DatabaseSchemaResource extends Resource
{
    /**
     * Handle the resource request.
     */
    public function handle(Request $request): Response
    {
        $tables = [];

        foreach (Config::array('assistant.tables') as $name => $table) {
            if (! is_array($table)) {
                continue;
            }

            $tables[] = [
                'table' => $name,
                'description' => $table['description'] ?? null,
                'columns' => $table['columns'] ?? null,
            ];
        }

        return Response::text(json_encode([
            'overview' => 'Read-only sales dataset. Monetary values are in USD. Order revenue is order_details.quantity_ordered * order_details.price_each. Only the tables below are accessible; authentication and framework tables are not exposed.',
            'tables' => $tables,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
