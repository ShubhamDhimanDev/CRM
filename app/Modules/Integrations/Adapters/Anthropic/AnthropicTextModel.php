<?php

namespace App\Modules\Integrations\Adapters\Anthropic;

use App\Modules\Ai\Contracts\TextModel;
use App\Modules\Ai\Contracts\TextModelFailed;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Queries\ActiveConnection;

/**
 * Claude as the service that writes summaries and drafts (DES-0045).
 */
class AnthropicTextModel implements TextModel
{
    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly AnthropicApi $api,
    ) {}

    public function label(): string
    {
        return AnthropicApi::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(AnthropicApi::KEY);
    }

    public function write(string $instructions, string $material): string
    {
        $connection = $this->connections->for(AnthropicApi::KEY) ?? throw new TextModelFailed(__('Claude is not connected.'));

        try {
            $message = $this->api->message($connection, $instructions, $material);
        } catch (IntegrationRequestFailed $exception) {
            throw new TextModelFailed(match (true) {
                $exception->isUnauthorized() => __('Claude does not accept the API key any more. Ask an administrator to check the connection.'),
                $exception->status === 402 => __('The Claude account has no credit left. Ask an administrator to add some.'),
                $exception->status === 429 => __('The limit of the Claude account is reached. Try again in a minute. If it stays, ask an administrator to check its spend limit.'),
                $exception->isOutage() => __('Claude does not answer at the moment. Try again in a few minutes.'),
                default => $exception->getMessage(),
            });
        }

        // Only a finished answer: a refusal can hold the start of one.
        return match ($message['stop_reason'] ?? null) {
            'end_turn' => $this->textOf($message),
            'refusal' => throw new TextModelFailed(__('Claude declined to write about this. Please write it yourself.')),
            default => throw new TextModelFailed(__('Claude did not finish the text. Try again.')),
        };
    }

    /**
     * @param  array<array-key, mixed>  $message
     */
    private function textOf(array $message): string
    {
        $text = '';

        foreach (is_array($message['content'] ?? null) ? $message['content'] : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return trim($text) === '' ? throw new TextModelFailed(__('Claude did not finish the text. Try again.')) : trim($text);
    }
}
