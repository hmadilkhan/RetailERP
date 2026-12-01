<?php

namespace App\Services\AiAssistant;

use App\Models\AiAssistant\AiConversation;

/**
 * The stored conversation as the chat window shows it: what the person typed
 * and what the assistant said, without the tool results, context notes and
 * model reasoning between them.
 */
class TranscriptView
{
    /** Starts the note sent with each message (time, date basis); the person's text is the block after it. */
    public const MARKER = '[Sent ';

    /** @return array<int, array{role: string, text: string, tables?: array<int, array<string, mixed>>, charts?: array<int, array<string, mixed>>}> */
    public static function of(AiConversation $conversation): array
    {
        $entries = [];

        foreach ($conversation->messages ?? [] as $message) {
            $entry = $message['role'] === 'user'
                ? self::person($message['content'])
                : self::assistant($message['content']);

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /** @param  array<int, array<string, mixed>>  $content */
    private static function person(array $content): ?array
    {
        $count = count($content);

        if ($count < 2) {
            return null;
        }

        $marker = $content[$count - 2];

        if (($marker['type'] ?? null) !== 'text' || ! str_starts_with((string) ($marker['text'] ?? ''), self::MARKER)) {
            return null;
        }

        return ['role' => 'user', 'text' => (string) ($content[$count - 1]['text'] ?? '')];
    }

    /** @param  array<int, array<string, mixed>>  $content */
    private static function assistant(array $content): ?array
    {
        $text = '';
        $charts = [];
        $tables = [];

        foreach ($content as $block) {
            if (($block['type'] ?? null) === 'tool_use' && ($block['name'] ?? '') === AssistantTools::SHOW_TABLE
                && ($table = AssistantTools::table((array) ($block['input'] ?? [])))) {
                $tables[] = $table;
            }

            if (($block['type'] ?? null) === 'tool_use' && ($block['name'] ?? '') === AssistantTools::SHOW_CHART
                && ($chart = AssistantTools::chart((array) ($block['input'] ?? [])))) {
                $charts[] = $chart;
            }

            if (($block['type'] ?? null) === 'text') {
                $text .= $block['text'] ?? '';
            }

            // An offer's message is what the person read.
            if (($block['type'] ?? null) === 'tool_use' && ($block['name'] ?? '') === AssistantTools::OFFER_REPLIES) {
                $said = AssistantTools::message((array) ($block['input'] ?? []));
                $text .= ($said !== '' && trim($text) !== '' ? "\n\n" : '').$said;
            }
        }

        if (trim($text) === '' && $charts === [] && $tables === []) {
            return null;
        }

        return ['role' => 'assistant', 'text' => trim($text)] + ($tables ? ['tables' => $tables] : []) + ($charts ? ['charts' => $charts] : []);
    }
}
