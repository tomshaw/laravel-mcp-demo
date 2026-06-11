<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Assistant Database Connection
    |--------------------------------------------------------------------------
    |
    | The connection the assistant query tool runs against. This should point
    | at a read-only MySQL user that has been granted SELECT on the business
    | tables below and nothing else. See config/database.php.
    |
    */

    'connection' => env('ASSISTANT_DB_CONNECTION', 'mysql_assistant'),

    /*
    |--------------------------------------------------------------------------
    | Maximum Rows
    |--------------------------------------------------------------------------
    |
    | A hard cap appended to every query so a model cannot pull the entire
    | dataset (or hang the database) in a single call.
    |
    */

    'max_rows' => 500,

    /*
    |--------------------------------------------------------------------------
    | Blocked Column Patterns
    |--------------------------------------------------------------------------
    |
    | Belt-and-braces denylist. Even though only the curated business tables
    | below are reachable, any query mentioning one of these substrings is
    | rejected outright so credentials can never be surfaced by accident.
    |
    */

    'blocked_column_patterns' => [
        'password',
        'remember_token',
        'two_factor',
        'secret',
        'credential',
        'token',
    ],

    /*
    |--------------------------------------------------------------------------
    | Curated, Described Schema
    |--------------------------------------------------------------------------
    |
    | The ONLY tables exposed to AI clients. This array is the single source of
    | truth: it both documents the data (column descriptions help the model
    | write accurate, insightful queries) and acts as the allowlist the query
    | tool validates against. Auth tables (users, sessions, passkeys,
    | password_reset_tokens) and framework tables (jobs, cache, migrations)
    | are deliberately absent and therefore unqueryable.
    |
    */

    'tables' => [

        'customers' => [
            'description' => 'Companies that place orders. One row per customer.',
            'columns' => [
                'id' => 'Primary key.',
                'customer_name' => 'Registered business name of the customer.',
                'contact_first_name' => 'First name of the primary contact.',
                'contact_last_name' => 'Last name of the primary contact.',
                'phone' => 'Contact phone number.',
                'city' => 'City of the customer.',
                'state' => 'State or province (may be null outside the US).',
                'postal_code' => 'Postal or ZIP code.',
                'country' => 'Country of the customer.',
                'sales_rep_employee_id' => 'FK to employees.id — the account owner (nullable).',
                'credit_limit' => 'Maximum credit extended to the customer, in USD.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'employees' => [
            'description' => 'Staff members, including the sales reps who own customer accounts. Self-referencing via reports_to_id.',
            'columns' => [
                'id' => 'Primary key.',
                'last_name' => 'Employee last name.',
                'first_name' => 'Employee first name.',
                'email' => 'Work email address.',
                'office_id' => 'FK to offices.id — the office the employee works from.',
                'reports_to_id' => 'FK to employees.id — this employee’s manager (nullable for the top of the chain).',
                'job_title' => 'Job title, e.g. "Sales Rep", "Sales Manager (NA)".',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'offices' => [
            'description' => 'Physical office locations employees belong to.',
            'columns' => [
                'id' => 'Primary key.',
                'city' => 'Office city.',
                'phone' => 'Office phone number.',
                'state' => 'State or province (nullable).',
                'country' => 'Office country.',
                'postal_code' => 'Postal or ZIP code.',
                'territory' => 'Sales territory code, e.g. "NA", "EMEA", "APAC".',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'product_lines' => [
            'description' => 'Categories that group products, e.g. "Classic Cars", "Motorcycles".',
            'columns' => [
                'id' => 'Primary key.',
                'product_line' => 'Name of the product line / category.',
                'text_description' => 'Plain-text description of the product line.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'products' => [
            'description' => 'Individual products available for sale.',
            'columns' => [
                'id' => 'Primary key.',
                'product_name' => 'Display name of the product.',
                'product_line_id' => 'FK to product_lines.id — the category.',
                'product_scale' => 'Model scale, e.g. "1:10".',
                'product_vendor' => 'Vendor/manufacturer of the product.',
                'product_description' => 'Marketing description of the product.',
                'quantity_in_stock' => 'Units currently in stock.',
                'buy_price' => 'Cost to acquire one unit, in USD.',
                'msrp' => 'Manufacturer suggested retail price, in USD.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'orders' => [
            'description' => 'Customer orders. One row per order; line items live in order_details.',
            'columns' => [
                'id' => 'Primary key.',
                'order_date' => 'Date the order was placed.',
                'required_date' => 'Date the customer needs the order by.',
                'shipped_date' => 'Date the order shipped (null if not yet shipped).',
                'status' => 'Order status: one of In Process, Shipped, On Hold, Disputed, Resolved, Cancelled.',
                'comments' => 'Free-text notes on the order (nullable).',
                'customer_id' => 'FK to customers.id — who placed the order.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'order_details' => [
            'description' => 'Line items belonging to an order. Revenue per line = quantity_ordered * price_each.',
            'columns' => [
                'id' => 'Primary key.',
                'order_id' => 'FK to orders.id — the parent order.',
                'product_id' => 'FK to products.id — the product sold.',
                'quantity_ordered' => 'Number of units ordered on this line.',
                'price_each' => 'Sale price per unit on this line, in USD (may differ from msrp).',
                'order_line_number' => 'Position of this line within the order.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

        'payments' => [
            'description' => 'Payments made by customers against their account.',
            'columns' => [
                'id' => 'Primary key.',
                'customer_id' => 'FK to customers.id — who paid.',
                'check_number' => 'Reference/check number for the payment.',
                'payment_date' => 'Date the payment was received.',
                'amount' => 'Payment amount, in USD.',
                'created_at' => 'Record creation timestamp.',
                'updated_at' => 'Record last-updated timestamp.',
            ],
        ],

    ],

];
