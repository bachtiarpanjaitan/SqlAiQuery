<?php

/**
 * =============================================================================
 * sql-ai-query — Usage Examples
 * =============================================================================
 */

require __DIR__ . '/vendor/autoload.php';

use SqlAiQuery\SqlAiQuery;
use SqlAiQuery\Schema\SchemaExtractor;

// ---------------------------------------------------------------------------
// EXAMPLE 1 — Quick start with ChatGPT + PDO schema auto-detection
// ---------------------------------------------------------------------------

$pdo = new PDO('mysql:host=127.0.0.1;dbname=shop', 'root', 'secret');

$result = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'])
    ->withSchemaFromPdo($pdo)
    ->generate('Show me the 10 most recent orders with the customer name and total amount');

echo "=== Example 1 — Quick start ===\n";
echo $result->getSql() . "\n\n";
echo "Context ID (save this for follow-ups): " . $result->getContextId() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 2 — Multi-turn conversation (follow-up questions)
// ---------------------------------------------------------------------------

$generator = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'], model: 'gpt-4o')
    ->withSchemaFromPdo($pdo)
    ->withStoragePath('/tmp/sql_ai_contexts')  // where to persist conversations
    ->build();

// First turn — starts a new conversation.
$r1 = $generator->generate('Get all customers who registered in the last 30 days');
$contextId = $r1->getContextId();

echo "=== Example 2a — First turn ===\n";
echo $result->getSql() . "\n\n";

// Second turn — continue the same conversation.
$r2 = $generator->followUp(
    'Now also include the number of orders each of those customers has placed',
    $contextId
);

echo "=== Example 2b — Follow-up ===\n";
echo $r2->getSql() . "\n\n";

// Third turn — refine further.
$r3 = $generator->followUp(
    'Filter to only customers who placed more than 3 orders',
    $contextId
);

echo "=== Example 2c — Second follow-up ===\n";
echo $r3->getSql() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 3 — Using Grok instead of ChatGPT
// ---------------------------------------------------------------------------

$result = SqlAiQuery::make()
    ->useGrok(apiKey: $_ENV['GROK_API_KEY'], model: 'grok-3')
    ->withSchemaFromPdo($pdo)
    ->generate('Find products with stock below the reorder level, grouped by category');

echo "=== Example 3 — Grok ===\n";
echo $result->getSql() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 4 — Provide schema as a PHP array (no live DB required)
// ---------------------------------------------------------------------------

$schema = [
    'users' => [
        'id'         => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'key' => 'PRI', 'extra' => 'auto_increment'],
        'name'       => ['type' => 'VARCHAR(255)',     'nullable' => false],
        'email'      => ['type' => 'VARCHAR(255)',     'nullable' => false, 'key' => 'UNI'],
        'created_at' => ['type' => 'TIMESTAMP',        'nullable' => false],
    ],
    'posts' => [
        'id'         => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'key' => 'PRI', 'extra' => 'auto_increment'],
        'user_id'    => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'foreign_key' => 'users.id'],
        'title'      => ['type' => 'VARCHAR(500)',     'nullable' => false],
        'body'       => ['type' => 'TEXT',             'nullable' => true],
        'published'  => ['type' => 'TINYINT(1)',       'nullable' => false, 'default' => '0'],
        'created_at' => ['type' => 'TIMESTAMP',        'nullable' => false],
    ],
    'comments' => [
        'id'         => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'key' => 'PRI', 'extra' => 'auto_increment'],
        'post_id'    => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'foreign_key' => 'posts.id'],
        'user_id'    => ['type' => 'BIGINT UNSIGNED', 'nullable' => false, 'foreign_key' => 'users.id'],
        'body'       => ['type' => 'TEXT',             'nullable' => false],
        'created_at' => ['type' => 'TIMESTAMP',        'nullable' => false],
    ],
];

$result = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'])
    ->withSchemaFromArray($schema)
    ->generate('Find all users who have published posts but no comments in the last 7 days');

echo "=== Example 4 — Schema from array ===\n";
echo $result->getSql() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 5 — Provide schema as DDL string
// ---------------------------------------------------------------------------

$ddl = <<<SQL
CREATE TABLE categories (
    id   INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL
);

CREATE TABLE products (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT NOT NULL REFERENCES categories(id),
    name        VARCHAR(255) NOT NULL,
    price       DECIMAL(10,2) NOT NULL,
    stock       INT NOT NULL DEFAULT 0
);
SQL;

$result = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'])
    ->withSchemaFromDdl($ddl)
    ->generate('Show the average price per category, sorted from highest to lowest');

echo "=== Example 5 — Schema from DDL ===\n";
echo $result->getSql() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 6 — Access the raw AI response (includes explanation)
// ---------------------------------------------------------------------------

$result = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'])
    ->withSchemaFromArray($schema)
    ->generate('Explain and generate a query to get the most active commenter per month');

echo "=== Example 6 — Raw response ===\n";
echo $result->getRawResponse() . "\n\n";
echo "=== Extracted SQL ===\n";
echo $result->getSql() . "\n\n";

// ---------------------------------------------------------------------------
// EXAMPLE 7 — Context management (list / delete stored contexts)
// ---------------------------------------------------------------------------

$generator = SqlAiQuery::make()
    ->useOpenAI(apiKey: $_ENV['OPENAI_API_KEY'])
    ->withSchemaFromArray($schema)
    ->withStoragePath('/tmp/sql_ai_contexts')
    ->build();

$store = $generator->getContextStore();

echo "=== Example 7 — Stored context IDs ===\n";
foreach ($store->list() as $id) {
    echo "  • {$id}\n";
}

// Delete a specific context when done.
// $generator->deleteContext($contextId);
