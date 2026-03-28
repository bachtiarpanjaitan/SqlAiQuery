<?php

namespace Btx\SqlAiQuery\Providers;

use OpenAI\Client;
use Btx\SqlAiQuery\Contracts\AIProviderInterface;
use Btx\SqlAiQuery\Context\ConversationContext;
use Btx\SqlAiQuery\Exceptions\ProviderException;

/**
 * Connects to the OpenAI Chat Completions endpoint (GPT-3.5, GPT-4, etc.).
 */
class OpenAIProvider implements AIProviderInterface
{
    public function __construct(
        private readonly Client $client,
        private readonly string $model = 'gpt-4o',
        private readonly float  $temperature = 0.2,
        private readonly int    $maxTokens = 2048,
    ) {}

    public function chat(string $message, ConversationContext $context): string
    {
        // Append the new user message to the context.
        $context->addUser($message);

        try {
            $response = $this->client->chat()->create([
                'model'       => $this->model,
                'temperature' => $this->temperature,
                'max_tokens'  => $this->maxTokens,
                'messages'    => $context->getMessages(),
            ]);
        } catch (\Throwable $e) {
            throw new ProviderException("OpenAI API error: {$e->getMessage()}", 0, $e);
        }

        $reply = $response->choices[0]->message->content ?? '';

        // Save the assistant reply back into the context.
        $context->addAssistant($reply);

        return $reply;
    }

    public function getName(): string
    {
        return 'openai';
    }

    public function getModel(): string
    {
        return $this->model;
    }
}
