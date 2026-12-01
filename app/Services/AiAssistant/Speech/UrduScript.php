<?php

namespace App\Services\AiAssistant\Speech;

use Anthropic\Client;
use Throwable;

/**
 * Spoken Urdu and Hindi sound alike, so speech-to-text often writes Urdu
 * in Devanagari (Hindi) script: measured on 2026-11-17, gpt-transcribe did
 * so for 8 to 9 of 12 longer sentences even when told the language was
 * Urdu. The words are right; only the script is wrong. This rewrites such
 * text with a small, fast model in the script the chat uses for Urdu: Roman
 * Urdu where the voice reads Roman (OpenAI), Urdu script otherwise, keeping
 * English words (the screen names the person says) in English letters.
 *
 * It runs at the end of the assistant's turn, not before it: the assistant reads
 * Hindi script as well as Urdu, and the rewrite took 0.75 to 1.5 s, measured
 * on 2026-11-25, that the person would otherwise wait in silence.
 */
class UrduScript
{
    /** @param  'roman'|'urdu'  $target */
    public function __construct(
        private ?Client $client,
        private string $model,
        private string $target = 'urdu',
    ) {}

    public static function needsConverting(string $text): bool
    {
        return preg_match('/\p{Devanagari}/u', $text) === 1;
    }

    /** The text in the chat's Urdu script; unchanged if it is not Devanagari, or if the conversion fails. */
    public function convert(string $text): string
    {
        if (! self::needsConverting($text) || $this->client === null) {
            return $text;
        }

        try {
            $message = $this->client->messages->create(
                maxTokens: 1000,
                model: $this->model,
                // A plain rewrite needs no reasoning, and every second counts in a spoken turn.
                thinking: ['type' => 'disabled'],
                outputConfig: ['effort' => 'low'],
                system: $this->target === 'roman'
                    ? 'You convert speech-to-text output from Devanagari script into Roman Urdu: Urdu written in Latin letters the everyday Pakistani way ("mujhe Orders dikhao", "yeh kya hai"). '
                        .'The speaker was talking Urdu; write exactly what they said, adding and removing nothing. '
                        .'English words the speaker used, such as sales, discount, branch, report or product names, are written as English. '
                        .'Reply with the converted text only.'
                    : 'You convert speech-to-text output from Devanagari script into Urdu script (the Perso-Arabic letters Urdu is written in). '
                        .'The speaker was talking Urdu; write exactly what they said with correct Urdu spelling, adding and removing nothing. '
                        .'Every Urdu word goes in Urdu letters, never in Roman (Latin) letters. '
                        .'Only English words the speaker used, such as sales, discount, branch, report or product names, stay in English letters. '
                        .'Reply with the converted text only.',
                messages: [['role' => 'user', 'content' => $text]],
            );
        } catch (Throwable $error) {
            report($error);

            return $text;
        }

        if ($message->stopReason === 'refusal') {
            return $text;
        }

        $converted = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $converted .= $block->text;
            }
        }

        $converted = trim($converted);

        return $converted === '' ? $text : $converted;
    }
}
