<?php

namespace Btx\SqlAiQuery;

use OpenAI;
use PDO;
use Btx\SqlAiQuery\Contracts\AIProviderInterface;
use Btx\SqlAiQuery\Context\ContextStore;
use Btx\SqlAiQuery\Exceptions\SqlAiQueryException;
use Btx\SqlAiQuery\Providers\GrokProvider;
use Btx\SqlAiQuery\Providers\OpenAIProvider;
use Btx\SqlAiQuery\Schema\SchemaExtractor;

/**
 * Primary entry-point and fluent builder for the SqlAiQuery package.
 *
 * Quick start (ChatGPT):
 * ----------------------
 *   $result = SqlAiQuery::make()
 *       ->useOpenAI('sk-...')
 *       ->withSchemaFromPdo($pdo)
 *       ->generate('List the 10 most recent orders with the customer name');
 *
 *   echo $result->getSql();
 *
 * Quick start (Grok):
 * -------------------
 *   $result = SqlAiQuery::make()
 *       ->useGrok('xai-...')
 *       ->withSchemaFromPdo($pdo)
 *       ->generate('List the 10 most recent orders with the customer name');
 */
class SqlAiQuery
{
    private ?AIProviderInterface $provider    = null;
    private string               $schema      = '';
    private string               $storagePath = '';
    private int                  $maxMessages = 20;
    private array                $only        = [];   // whitelist of table/view names

    // -------------------------------------------------------------------------
    // Factory
    // -------------------------------------------------------------------------

    public static function make(): static
    {
        return new static();
    }

    // -------------------------------------------------------------------------
    // Provider configuration
    // -------------------------------------------------------------------------

    /**
     * Use OpenAI (ChatGPT).
     *
     * @param  string  $apiKey   Your OpenAI API key (sk-...).
     * @param  string  $model    Defaults to gpt-4o.
     */
    public function useOpenAI(string $apiKey, string $model = 'gpt-4o', float $temperature = 0.2, int $maxTokens = 2048): static
    {
        $client = OpenAI::client($apiKey);
        $this->provider = new OpenAIProvider($client, $model, $temperature, $maxTokens);
        return $this;
    }

    /**
     * Use Custom AI.
     *
     * @param  string  $apiKey   Your Custom API key
     * @param  string  $model    Defaults to gpt-4o.
     */
    public function useCustomAI(string $apiKey, string $model = 'gpt-4o', float $temperature = 0.2, int $maxTokens = 2048): static
    {
        $client = OpenAI::factory()
            ->withApiKey($apiKey)
            ->withBaseUri(config('btxai.ai_base_url'))
            ->make();
        $this->provider = new OpenAIProvider($client, $model, $temperature, $maxTokens);
        return $this;
    }

    /**
     * Use xAI Grok.
     *
     * @param  string  $apiKey   Your xAI API key (xai-...).
     * @param  string  $model    Defaults to grok-3.
     */
    public function useGrok(string $apiKey, string $model = 'grok-3', float $temperature = 0.2, int $maxTokens = 2048): static
    {
        // Grok uses the OpenAI-compatible API with a custom base URL.
        $client = OpenAI::factory()
            ->withApiKey($apiKey)
            ->withBaseUri(config('btxai.ai_base_url'))
            ->make();

        $this->provider = new GrokProvider($client, $model, $temperature, $maxTokens);
        return $this;
    }

    /**
     * Inject a custom AI provider (e.g. for testing or other vendors).
     */
    public function useProvider(AIProviderInterface $provider): static
    {
        $this->provider = $provider;
        return $this;
    }


    // -------------------------------------------------------------------------
    // Schema filtering
    // -------------------------------------------------------------------------

    /**
     * Whitelist specific tables and/or views to include in the schema.
     * Any table/view not listed here will be invisible to the AI.
     *
     * Works with withSchemaFromPdo() and withSchemaFromArray().
     *
     * @param  string  ...$tables  e.g. ->only('orders', 'customers', 'vw_sales')
     */
    public function only(string ...$tables): static
    {
        $this->only = array_values($tables);
        return $this;
    }

    // -------------------------------------------------------------------------
    // Schema configuration
    // -------------------------------------------------------------------------

    /** Auto-introspect schema from a live PDO connection. */
    public function withSchemaFromPdo(PDO $pdo, ?string $database = null): static
    {
        $this->schema = SchemaExtractor::fromPdo($pdo, $database, $this->only);
        return $this;
    }

    /** Provide schema as a PHP array (table → columns). */
    public function withSchemaFromArray(array $schema): static
    {
        $this->schema = SchemaExtractor::fromArray($schema, $this->only);
        return $this;
    }

    /** Provide schema as raw DDL SQL string. */
    public function withSchemaFromDdl(string $ddl): static
    {
        $this->schema = SchemaExtractor::fromDdl($ddl);
        return $this;
    }

    /** Provide an already-formatted schema description string. */
    public function withSchema(string $schema): static
    {
        $this->schema = $schema;
        return $this;
    }

    // -------------------------------------------------------------------------
    // Context storage
    // -------------------------------------------------------------------------

    /** Override the default context storage directory. */
    public function withStoragePath(string $path): static
    {
        $this->storagePath = $path;
        return $this;
    }

    /** Maximum number of non-system messages to keep in context. */
    public function withMaxContextMessages(int $n): static
    {
        $this->maxMessages = $n;
        return $this;
    }

    // -------------------------------------------------------------------------
    // Build & delegate
    // -------------------------------------------------------------------------

    public function build(): QueryGenerator
    {
        if ($this->provider === null) {
            throw new SqlAiQueryException('No AI provider configured. Call useOpenAI() or useGrok() first.');
        }

        $store     = new ContextStore($this->storagePath);
        $generator = new QueryGenerator($this->provider, $store, $this->schema, maxContextMessages: $this->maxMessages);

        return $generator;
    }

    /**
     * Shorthand: build and call generate() in one step.
     */
    public function generate(string $request, ?string $contextId = null): QueryResult
    {
        return $this->build()->generate($request, $contextId);
    }
}
