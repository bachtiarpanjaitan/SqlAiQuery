<?php

namespace Btx\SqlAiQuery;

use Btx\SqlAiQuery\Contracts\AIProviderInterface;
use Btx\SqlAiQuery\Context\ConversationContext;
use Btx\SqlAiQuery\Context\ContextStore;
use Btx\SqlAiQuery\Exceptions\SqlAiQueryException;

/**
 * Core engine: takes a natural-language request, enriches the AI context with
 * the database schema, and returns a QueryResult containing the generated SQL.
 */
class QueryGenerator
{
    private const DEFAULT_SYSTEM_TEMPLATE = <<<'PROMPT'
You are an expert database engineer and SQL assistant.
Your sole responsibility is to generate correct, efficient SQL queries based on the
database schema provided below.

Rules you MUST follow:
1. Output ONLY the SQL query, wrapped in a ```sql code block.
2. Do NOT include any explanation unless the user explicitly asks for one.
3. Always use proper JOIN syntax; avoid implicit comma joins.
4. Use table aliases to keep queries readable.
5. Never use SELECT *; always list the required columns explicitly.
6. If the user's request is ambiguous, ask a clarifying question instead of guessing.
7. If the request cannot be expressed in SQL, say so clearly.

{schema}
PROMPT;

    public function __construct(
        private readonly AIProviderInterface $provider,
        private readonly ContextStore        $contextStore,
        private string                       $schema = '',
        private string                       $systemTemplate = self::DEFAULT_SYSTEM_TEMPLATE,
        private int                          $maxContextMessages = 20,
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Generate a SQL query for the given natural-language request.
     *
     * @param  string       $request   Natural-language description of what you need.
     * @param  string|null  $contextId Existing context ID to continue a conversation,
     *                                 or null to start a fresh one.
     * @return QueryResult
     */
    public function generate(string $request, ?string $contextId = null): QueryResult
    {
        $context = $this->resolveContext($contextId);

        // Inject the system prompt on a fresh context.
        if ($context->count() === 0) {
            $context->addSystem($this->buildSystemPrompt());
        }

        // Trim to prevent context from growing indefinitely.
        $context->trimToLastN($this->maxContextMessages);

        // Ask the AI.
        $reply = $this->provider->chat($request, $context);

        // Persist the updated context.
        $this->contextStore->save($context);

        return new QueryResult($reply, $context->getContextId());
    }

    /**
     * Continue an existing conversation using its context ID.
     * Alias for generate() with a mandatory contextId.
     */
    public function followUp(string $request, string $contextId): QueryResult
    {
        return $this->generate($request, $contextId);
    }

    /**
     * Start a completely new conversation (ignores any existing context).
     */
    public function fresh(string $request): QueryResult
    {
        return $this->generate($request, null);
    }

    // -------------------------------------------------------------------------
    // Schema helpers
    // -------------------------------------------------------------------------

    public function setSchema(string $schema): static
    {
        $this->schema = $schema;
        return $this;
    }

    public function getSchema(): string
    {
        return $this->schema;
    }

    // -------------------------------------------------------------------------
    // Context management
    // -------------------------------------------------------------------------

    public function getContextStore(): ContextStore
    {
        return $this->contextStore;
    }

    public function deleteContext(string $contextId): void
    {
        $this->contextStore->delete($contextId);
    }

    // -------------------------------------------------------------------------
    // Internals
    // -------------------------------------------------------------------------

    private function resolveContext(?string $contextId): ConversationContext
    {
        if ($contextId !== null && $this->contextStore->exists($contextId)) {
            return $this->contextStore->load($contextId);
        }

        return new ConversationContext($contextId);
    }

    private function buildSystemPrompt(): string
    {
        if (empty($this->schema)) {
            throw new SqlAiQueryException('No database schema provided. Call setSchema() first.');
        }

        return str_replace('{schema}', $this->schema, $this->systemTemplate);
    }
}
