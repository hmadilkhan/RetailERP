<?php

namespace App\Services\AiAssistant;

/**
 * One turn from the model.
 *
 * `content` is stored and sent back on the next call exactly as it arrived,
 * including blocks this application never reads (the model's reasoning):
 * the API rejects a history whose earlier turns were altered.
 */
final class AgentReply
{
    /** @param  array<int, array<string, mixed>>  $content */
    public function __construct(
        public readonly array $content,
        public readonly string $stopReason,
        // The offer_replies message was already handed out through onText as it streamed.
        public readonly bool $messageStreamed = false,
    ) {}

    public function text(): string
    {
        return collect($this->content)
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
    }

    /** @return array<int, array{id: string, name: string, input: array<string, mixed>}> */
    public function toolUses(): array
    {
        return collect($this->content)
            ->where('type', 'tool_use')
            ->map(fn (array $block) => [
                'id' => (string) $block['id'],
                'name' => (string) $block['name'],
                'input' => (array) ($block['input'] ?? []),
            ])
            ->values()
            ->all();
    }

    public function wasRefused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
