<?php

namespace App\Services\AiAssistant;

use App\Services\AiAssistant\Tools\ToolRegistry;

/**
 * Every tool the model is given: the data tools this login may use, and
 * offer_replies (the reply with follow-up buttons, which ends the turn).
 */
class AssistantTools
{
    public const OFFER_REPLIES = 'offer_replies';

    public const MAX_REPLIES = 4;

    public const MAX_REPLY_CHARS = 60;

    public function __construct(private ToolRegistry $registry) {}

    /** @return array<int, array<string, mixed>> */
    public function definitions(AssistantUser $user): array
    {
        // Every call's input streams as it is written, so an offer's message
        // shows word by word. The input is then not validated by the API;
        // each tool checks its own.
        $tools = [...$this->registry->definitionsFor($user), self::offerReplies()];

        return array_map(fn (array $tool) => [...$tool, 'eager_input_streaming' => true], $tools);
    }

    /** @return array<string, mixed> */
    private static function offerReplies(): array
    {
        return [
            'name' => self::OFFER_REPLIES,
            'description' => 'Send your final message to the person with up to four short follow-up questions as buttons under it, so they can ask the next thing with one click. '
                .'Put your whole answer in message. Text you write outside it is shown too, so before data tools write nothing or a few words at most ("Dekhti hoon..."), and never repeat the answer outside message. '
                .'Call it last, after your data tools; your turn then ends and waits for the person.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'message' => [
                        'type' => 'string',
                        'description' => 'Your message, exactly as the person should read it in the chat.',
                    ],
                    'replies' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'maxLength' => self::MAX_REPLY_CHARS],
                        'minItems' => 1,
                        'maxItems' => self::MAX_REPLIES,
                        'description' => 'Follow-ups the person is likely to want next, written as they would type them, in their language.',
                    ],
                ],
                'required' => ['message', 'replies'],
                'additionalProperties' => false,
            ],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public static function message(array $input): string
    {
        return is_string($input['message'] ?? null) ? trim($input['message']) : '';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{options: array<int, string>}
     */
    public static function replies(array $input): array
    {
        $options = collect(is_array($input['replies'] ?? null) ? $input['replies'] : [])
            ->filter(fn ($reply) => is_string($reply) && trim($reply) !== '')
            ->map(fn (string $reply) => mb_substr(trim($reply), 0, self::MAX_REPLY_CHARS))
            ->unique()
            ->take(self::MAX_REPLIES)
            ->values()
            ->all();

        return ['options' => $options];
    }
}
