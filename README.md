# Laravel MCP — Sales Data Assistant Demo

This project demonstrates a read-only [Model Context Protocol](https://modelcontextprotocol.io)
(MCP) server built with [Laravel MCP](https://github.com/laravel/mcp). It lets an AI assistant like
Claude answer natural-language questions over a real sales database — *"who were our top five
customers last quarter?"*, *"show me revenue by product line for 2004"* — by calling curated,
guard-railed tools instead of being handed raw database access.

The dataset is the well-known [Classic Models](https://www.mysqltutorial.org/mysql-sample-database.aspx)
sample database (a scale-model car retailer): customers, orders, products, payments and more. Nothing
here is specific to it, though — the same patterns apply to any Laravel application's data.

## What it does

The server exposes one MCP endpoint backed by a **read-only** connection to the sales data. A model
connects, reads a described schema, and either calls purpose-built tools or composes its own guarded
SQL `SELECT` statements to investigate the data and summarise findings.

Two safety boundaries are enforced at all times:

- **Read-only by construction** — only `SELECT`/`WITH` queries run; writes and DDL are rejected, and
  the underlying database user is granted `SELECT` on the business tables only.
- **A curated allowlist** — `config/assistant.php` is the single source of truth for which tables are
  reachable and what each column means. Authentication, credentials, sessions and framework tables are
  never exposed, and a per-query denylist blocks credential columns as a belt-and-braces measure.

### Tools the assistant can call

| Name | Purpose |
| --- | --- |
| `revenue-report` | Aggregate sales revenue by time period (month/quarter/year) or dimension (product line, customer, sales rep, office). |
| `top-products` | Rank best-selling products by revenue or units sold, optionally within a date range. |
| `top-customers` | Rank highest-value customers by revenue or number of orders. |
| `search-customers` | Find customers by partial name, country, city or sales rep. |
| `customer-overview` | Financial summary for one customer: billed, paid and outstanding balance. |
| `list-orders` | List orders with computed totals, filtered by status, customer or date range. |
| `accounts-receivable` | Outstanding balances per customer (billed minus paid). |
| `run-assistant-query` | Run a single guarded read-only SQL `SELECT` against the business tables. |

It also ships a **`database-schema` resource** (the curated, plain-language schema the model reads
first) and a **`revenue-insights` prompt** that kicks off a guided revenue analysis.

## Stack

Built with PHP 8.5, Laravel 13, Laravel MCP v0, Livewire 4 + Flux UI, Tailwind CSS 4, and Pest 4.
Static analysis is via Larastan (level max) and formatting via Laravel Pint.

## Requirements

- PHP 8.3+ (8.5 recommended)
- Composer
- Node.js 20+ (for building front-end assets)
- An MCP client to connect with (e.g. Claude Desktop), or the built-in MCP Inspector

## Getting started

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm run build
```

By default the app uses SQLite and seeds the full Classic Models dataset. To point the assistant's
read-only connection at the same SQLite database for local development, add this to your `.env`:

```dotenv
ASSISTANT_DB_CONNECTION=sqlite
```

The app ships standard Fortify authentication with registration enabled — create an account at
`/register`, after which the web MCP endpoint has an authenticated user for authorization and rate
limiting. For local development you can connect over stdio instead (below), which needs no sign-in.

## Trying the server

**MCP Inspector** — the fastest way to exercise the tools before any AI client touches them:

```bash
php artisan mcp:inspector assistant
```

**Claude Desktop (local stdio)** — Claude launches the server directly; no running web server or bridge
required. Add this to your `claude_desktop_config.json`, using an absolute path to `artisan`:

```json
{
  "mcpServers": {
    "assistant": {
      "command": "php",
      "args": [
        "/absolute/path/to/laravel-mcp-demo/artisan",
        "mcp:start",
        "assistant"
      ]
    }
  }
}
```

Then ask Claude something like *"Using the assistant server, what were the top product lines by revenue
in 2004?"*

## Choosing a database connection

The connection the assistant queries is set by `ASSISTANT_DB_CONNECTION` and resolved through
`config/assistant.php`:

- **Local development** — point it at the seeded SQLite database (`ASSISTANT_DB_CONNECTION=sqlite`).
- **Production** — define a dedicated MySQL connection (`mysql_assistant` is pre-wired in
  `config/database.php`) whose user has been granted `SELECT` on the business tables **and nothing
  else**. See the `DB_ASSISTANT_*` variables in `.env.example`.

Either way the application code is identical — only configuration changes.

## How it's structured

```
routes/ai.php                              # Registers the server over web (/mcp/assistant) and local stdio
config/assistant.php                       # Connection, row cap, denylist + curated table/column allowlist
app/Mcp/Servers/AssistantServer.php        # The MCP server: tools, resource, prompt and instructions
app/Mcp/Tools/                             # The eight curated tools
app/Mcp/Resources/DatabaseSchemaResource.php
app/Mcp/Prompts/RevenueInsightsPrompt.php
app/Mcp/Concerns/InteractsWithAssistantDatabase.php  # Shared connection, row cap & SQL helpers
database/seeders/ + database/seeders/data/ # Classic Models sample data (JSON), seeded in FK order
```

The web endpoint is protected by the `auth` middleware and a `throttle:mcp` rate limiter (defined in
`AppServiceProvider`), while the same server is also registered over stdio for local clients.

## Testing

```bash
php artisan test
```

Or run the full quality suite — Pint, Larastan (level max) and Pest — together:

```bash
composer test
```

Convenience aliases are also available: `composer format` (Pint) and `composer analyze` (Larastan).

## License

MIT.
