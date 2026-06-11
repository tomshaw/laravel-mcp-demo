<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Description('Kicks off a revenue analysis of the sales dataset for an optional time period, guiding the model to use the schema resource and the assistant query tool.')]
class RevenueInsightsPrompt extends Prompt
{
    /**
     * Handle the prompt request.
     */
    public function handle(Request $request): Response
    {
        $period = $request->string('period', 'all available history')->toString();

        return Response::text(<<<PROMPT
            You are a sales analyst working with a read-only SQL dataset.

            1. Read the "database-schema" resource to learn the available tables and columns.
            2. Use the "run-assistant-query" tool (read-only SELECT statements) to investigate
               revenue for {$period}. Order revenue is order_details.quantity_ordered * order_details.price_each.
            3. Surface deep insights, for example: revenue trend over time, top product lines and
               products, highest-value customers, sales-rep and office performance, and the gap
               between orders placed and payments received.

            Run one query at a time, build on previous results, and finish with a concise summary
            of the most actionable findings backed by the numbers you retrieved.
            PROMPT);
    }

    /**
     * Get the prompt's arguments.
     *
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'period',
                description: 'Optional time period to focus the analysis on, e.g. "2004", "the last 12 months", or "Q1 2005".',
                required: false,
            ),
        ];
    }
}
