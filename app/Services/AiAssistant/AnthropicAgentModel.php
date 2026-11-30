<?php

namespace App\Services\AiAssistant;

use Anthropic\Beta\Messages\BetaInputJSONDelta;
use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaRawContentBlockStartEvent;
use Anthropic\Beta\Messages\BetaRawContentBlockStopEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Closure;

/**
 * The assistant's model, through Anthropic's official PHP SDK (ported from
 * the ssis demo guide).
 *
 * The conversation is kept in the API's own wire shape, and the SDK sends
 * that shape through unchanged (an empty tool input goes out as `{}`), so
 * nothing is translated on the way in. On the way out the streamed events
 * are folded into the finished message with the SDK's accumulator and
 * serialised back to the wire shape for storage.
 *
 * Server-side fallback is on: if the model's safety classifiers decline a
 * request, the API retries it on the recommended model, on the same stream.
 * A decline that no model takes still ends as `refusal`, which
 * RunAssistantTurn replaces with a line of its own.
 */
class AnthropicAgentModel implements AgentModel
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private Client $client,
        private string $model,
        private string $effort,
        private int $maxTokens,
    ) {}

    public function reply(array $system, array $tools, array $messages, Closure $onText, ?Closure $onTool = null): AgentReply
    {
        $stream = $this->client->beta->messages->createStream(
            maxTokens: $this->maxTokens,
            messages: $messages,
            model: $this->model,
            system: $system,
            tools: $tools,
            // Thinking is always on for this model family; effort is the only
            // control, and a chat wants a quick answer.
            thinking: ['type' => 'adaptive'],
            outputConfig: ['effort' => $this->effort],
            fallbacks: 'default',
            betas: [self::FALLBACK_BETA],
            // Caches the whole chat so far, not just the system prompt: each
            // call resends the chat, and the chat only ever grows at its end,
            // so every call reads the last one's prefix (ssis: a long chat
            // went from about $3.9 to $0.8).
            cacheControl: ['type' => 'ephemeral'],
        );

        $accumulator = MessageAccumulator::forBetaMessages();
        /** @var array<int, array{id: string, name: string, json: string, message: ?StreamedJsonString, spoke: bool}> $calls */
        $calls = [];
        $messageStreamed = false;
        $wroteText = false;

        foreach ($stream as $event) {
            $accumulator->accumulate($event);

            if ($event instanceof BetaRawContentBlockStartEvent && $event->contentBlock instanceof BetaToolUseBlock) {
                $calls[$event->index] = [
                    'id' => $event->contentBlock->id,
                    'name' => $event->contentBlock->name,
                    'json' => '',
                    'message' => $event->contentBlock->name === AssistantTools::OFFER_REPLIES ? new StreamedJsonString('message') : null,
                    'spoke' => false,
                ];

                continue;
            }

            if ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta) {
                $onText($event->delta->text);
                $wroteText = $wroteText || trim($event->delta->text) !== '';

                continue;
            }

            // The tool call's input streams as raw JSON; an offer's message is
            // read out of it as it grows.
            if ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaInputJSONDelta && isset($calls[$event->index])) {
                $calls[$event->index]['json'] .= $event->delta->partialJSON;

                if ($calls[$event->index]['message'] && ($text = $calls[$event->index]['message']->feed($event->delta->partialJSON)) !== '') {
                    $first = ! $calls[$event->index]['spoke'];
                    $onText(($first && $wroteText ? "\n\n" : '').$text);
                    $calls[$event->index]['spoke'] = true;
                    $wroteText = true;
                    $messageStreamed = true;
                }

                continue;
            }

            if ($event instanceof BetaRawContentBlockStopEvent && isset($calls[$event->index]) && $onTool) {
                $call = $calls[$event->index];
                $input = json_decode($call['json'] === '' ? '{}' : $call['json'], true);

                // A cut-off or malformed input is left for the turn to deal with.
                if (is_array($input)) {
                    $onTool(['id' => $call['id'], 'name' => $call['name'], 'input' => $input]);
                }
            }
        }

        /** @var array{content?: array<int, array<string, mixed>>, stop_reason?: ?string} $message */
        $message = json_decode(json_encode($accumulator->message(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return new AgentReply(
            self::echoable($message['content'] ?? []),
            (string) ($message['stop_reason'] ?? 'end_turn'),
            $messageStreamed,
        );
    }

    /**
     * The turn as it may be sent back on the next request.
     *
     * After a fallback in the middle of a reply, the declined model's
     * reasoning and tool calls before the (last) fallback block must not be
     * echoed; its text, the fallback block itself in its place, and
     * everything after it are kept.
     *
     * @param  array<int, array<string, mixed>>  $content
     * @return array<int, array<string, mixed>>
     */
    public static function echoable(array $content): array
    {
        $boundary = null;

        foreach ($content as $index => $block) {
            if (($block['type'] ?? null) === 'fallback') {
                $boundary = $index;
            }
        }

        if ($boundary === null) {
            return array_values($content);
        }

        $kept = [];

        foreach ($content as $index => $block) {
            $type = $block['type'] ?? null;

            if ($index < $boundary && ! in_array($type, ['text', 'fallback'], true)) {
                continue;
            }

            $kept[] = $block;
        }

        return $kept;
    }
}
