<?php

namespace App\Services\AiAssistant\Speech;

/** The assistant's ears: a 16 kHz mono WAV recording turned into text. */
interface SpeechToText
{
    /**
     * What was said, or null when nothing could be made out. $words are names
     * the person is likely to say (see SpeechVocabulary), for a transcriber
     * that takes a hint.
     *
     * @param  array<int, string>  $words
     */
    public function transcribe(string $wav, string $lang, array $words = []): ?string;
}
