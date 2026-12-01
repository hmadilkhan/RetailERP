<?php

namespace App\Services\AiAssistant\Speech;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * ElevenLabs text to speech over REST (no SDK), for speaking only: the
 * assistant listens through OpenAI (ported from the ssis demo guide).
 *
 * The voice is Reva, Warm Urdu Narration (a library voice, which the API
 * allows on a paid plan only), chosen by ear on 2026-11-25. The voice is
 * only the sound; how words are said is the model's. eleven_multilingual_v2
 * has no Urdu among its 29 languages and guessed the unwritten vowels of
 * Urdu script the Arabic way (ٹک as "tack", خلاصہ as "khalasa", heard
 * 2026-11-27), so the model is eleven_v4_turbo, told the language: chosen
 * by ear the same day over v2, v3 and v4, and the fastest of them (first
 * audio after about 0.6 s, streamed). The very first request after a quiet
 * spell can take several seconds; the fillers loaded when the voice is
 * switched on absorb it.
 *
 * The key travels in a header, not the URL, so it stays out of logs.
 */
class ElevenLabsSpeech implements TextToSpeech
{
    private const URL = 'https://api.elevenlabs.io/v1/text-to-speech/%s/stream?output_format=mp3_44100_128';

    /** @param  array{ur: string, en: string}  $voices  voice ids */
    public function __construct(
        private string $key,
        private string $model,
        private array $voices,
    ) {}

    public function speak(string $text, string $lang): string
    {
        return (string) $this->open($text, $lang);
    }

    /** Streamed: playback can start on the first bytes. */
    public function open(string $text, string $lang): StreamInterface
    {
        $voice = $this->voices[$lang] ?? $this->voices['ur'];

        // 429 = too many requests at once for the plan (seen live 2026-12-01 on long answers):
        // wait a moment and try again, twice, before the sentence is given up.
        for ($attempt = 1; ; $attempt++) {
            $response = Http::withHeaders(['xi-api-key' => $this->key])
                ->withOptions(['stream' => true])
                ->timeout(30)
                ->post(sprintf(self::URL, rawurlencode($voice)), [
                    // Amounts in words and a few words respelled, as Reva says them right.
                    'text' => $lang === 'ur' ? SpokenUrdu::forVoice($text) : $text,
                    'model_id' => $this->model,
                    'language_code' => $lang,
                ]);

            if ($response->status() !== 429 || $attempt === 3) {
                break;
            }

            usleep(700_000 * $attempt);
        }

        if (! $response->successful()) {
            throw new RuntimeException("ElevenLabs text to speech failed with HTTP {$response->status()}.");
        }

        return $response->toPsrResponse()->getBody();
    }
}
