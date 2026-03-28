<?php

namespace Btx\SqlAiQuery\Contracts;

use Btx\SqlAiQuery\Context\ConversationContext;

interface AIProviderInterface
{
    /**
     * Send a message to the AI and get a response.
     *
     * @param  string               $message
     * @param  ConversationContext  $context
     * @return string
     */
    public function chat(string $message, ConversationContext $context): string;

    /**
     * Get the provider name.
     */
    public function getName(): string;
}
