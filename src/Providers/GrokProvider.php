<?php

namespace Btx\SqlAiQuery\Providers;

use OpenAI\Client;
use Btx\SqlAiQuery\Contracts\AIProviderInterface;
use Btx\SqlAiQuery\Context\ConversationContext;
use Btx\SqlAiQuery\Exceptions\ProviderException;

/**
 * Connects to xAI's Grok API.
 *
 * Grok exposes an OpenAI-compatible endpoint, so we reuse the openai-php/client
 * pointed at https://api.x.ai/v1.
 */
class GrokProvider implements AIProviderInterface
{
    public function __construct(
        private readonly Client $client,
        private readonly string $model = 'grok-3',
        private readonly float  $temperature = 0.2,
        private readonly int    $maxTokens = 2048,
    ) {}

    public function chat(string $message, ConversationContext $context): string
    {
        $context->addUser($message);

        try {
            $response = $this->client->chat()->create([
                'model'       => $this->model,
                'temperature' => $this->temperature,
                'max_tokens'  => $this->maxTokens,
                'messages'    => $context->getMessages(),
            ]);
        } catch (\Throwable $e) {
            throw new ProviderException("Grok API error: {$e->getMessage()}", 0, $e);
        }

        $reply = $response->choices[0]->message->content ?? '';

        $context->addAssistant($reply);

        return $reply;
    }

    public function getName(): string
    {
        return 'grok';
    }

    public function getModel(): string
    {
        return $this->model;
    }
}
