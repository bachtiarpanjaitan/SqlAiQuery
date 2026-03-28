<?php

namespace Btx\SqlAiQuery\Context;

use Btx\SqlAiQuery\Exceptions\SqlAiQueryException;

/**
 * Persists conversation contexts to the filesystem so that chat history
 * survives between PHP requests / CLI invocations.
 */
class ContextStore
{
    private string $storagePath;

    public function __construct(string $storagePath = '')
    {
        $this->storagePath = rtrim($storagePath ?: sys_get_temp_dir() . '/sql_ai_contexts', '/');

        if (!is_dir($this->storagePath)) {
            mkdir($this->storagePath, 0755, true);
        }
    }

    // -------------------------------------------------------------------------
    // CRUD
    // -------------------------------------------------------------------------

    public function save(ConversationContext $context): void
    {
        $path = $this->pathFor($context->getContextId());
        file_put_contents($path, $context->toJson(), LOCK_EX);
    }

    public function load(string $contextId): ConversationContext
    {
        $path = $this->pathFor($contextId);

        if (!file_exists($path)) {
            throw new SqlAiQueryException("Context '{$contextId}' not found in store.");
        }

        return ConversationContext::fromJson(file_get_contents($path));
    }

    public function exists(string $contextId): bool
    {
        return file_exists($this->pathFor($contextId));
    }

    public function delete(string $contextId): void
    {
        $path = $this->pathFor($contextId);

        if (file_exists($path)) {
            unlink($path);
        }
    }

    /** Return all stored context IDs. */
    public function list(): array
    {
        $files = glob($this->storagePath . '/*.json') ?: [];
        return array_map(
            fn($f) => basename($f, '.json'),
            $files
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function pathFor(string $contextId): string
    {
        // Sanitise to prevent directory traversal.
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $contextId);
        return $this->storagePath . '/' . $safe . '.json';
    }
}
