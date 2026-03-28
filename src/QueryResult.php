<?php

namespace Btx\SqlAiQuery;

/**
 * Wraps the AI response and provides helpers to extract the SQL query.
 */
class QueryResult
{
    public function __construct(
        private readonly string $rawResponse,
        private readonly string $contextId,
    ) {}

    /**
     * Extract only the SQL statement from the AI response,
     * stripping any Markdown code fences and surrounding explanation.
     */
    public function getSql(): string
    {
        // Strip ```sql ... ``` or ``` ... ``` fences.
        if (preg_match('/```(?:sql)?\s*([\s\S]*?)```/i', $this->rawResponse, $matches)) {
            return trim($matches[1]);
        }

        // Fallback: try to grab anything that looks like a SQL statement.
        if (preg_match('/(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|WITH)[\s\S]+?;/i', $this->rawResponse, $matches)) {
            return trim($matches[0]);
        }

        // Last resort – return the full trimmed response.
        return trim($this->rawResponse);
    }

    /** The full, unprocessed response from the AI (may contain explanation). */
    public function getRawResponse(): string
    {
        return $this->rawResponse;
    }

    /** The context ID that was used (useful for continuing the conversation). */
    public function getContextId(): string
    {
        return $this->contextId;
    }

    public function __toString(): string
    {
        return $this->getSql();
    }
}
