<?php

namespace Btx\SqlAiQuery\Context;

/**
 * Stores and manages the full conversation history so the AI
 * can understand the flow of previous messages.
 */
class ConversationContext
{
    /** @var array<int, array{role: string, content: string}> */
    private array $messages = [];

    private string $contextId;

    public function __construct(?string $contextId = null)
    {
        $this->contextId = $contextId ?? $this->generateId();
    }

    // -------------------------------------------------------------------------
    // Adding messages
    // -------------------------------------------------------------------------

    public function addSystem(string $content): static
    {
        // Only one system message allowed; always prepend/replace.
        $this->messages = array_filter(
            $this->messages,
            fn($m) => $m['role'] !== 'system'
        );

        array_unshift($this->messages, ['role' => 'system', 'content' => $content]);

        return $this;
    }

    public function addUser(string $content): static
    {
        $this->messages[] = ['role' => 'user', 'content' => $content];
        return $this;
    }

    public function addAssistant(string $content): static
    {
        $this->messages[] = ['role' => 'assistant', 'content' => $content];
        return $this;
    }

    // -------------------------------------------------------------------------
    // Accessors
    // -------------------------------------------------------------------------

    /**
     * @return array<int, array{role: string, content: string}>
     */
    public function getMessages(): array
    {
        return array_values($this->messages);
    }

    public function getContextId(): string
    {
        return $this->contextId;
    }

    public function isEmpty(): bool
    {
        return count($this->messages) === 0;
    }

    public function count(): int
    {
        return count($this->messages);
    }

    // -------------------------------------------------------------------------
    // Serialisation (persist / restore context between requests)
    // -------------------------------------------------------------------------

    public function toArray(): array
    {
        return [
            'context_id' => $this->contextId,
            'messages'   => $this->messages,
        ];
    }

    public static function fromArray(array $data): static
    {
        $instance = new static($data['context_id'] ?? null);
        $instance->messages = $data['messages'] ?? [];
        return $instance;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    public static function fromJson(string $json): static
    {
        return static::fromArray(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Trim oldest non-system messages to keep context within a token budget. */
    public function trimToLastN(int $n): static
    {
        $system  = array_values(array_filter($this->messages, fn($m) => $m['role'] === 'system'));
        $rest    = array_values(array_filter($this->messages, fn($m) => $m['role'] !== 'system'));

        if (count($rest) > $n) {
            $rest = array_slice($rest, -$n);
        }

        $this->messages = array_merge($system, $rest);
        return $this;
    }

    private function generateId(): string
    {
        return 'ctx_' . bin2hex(random_bytes(8));
    }
}
