<?php

namespace App\Services\AiAssistant\Speech;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OpenAI speech to text over REST (no SDK): `/v1/audio/transcriptions`.
 * Ported from the ssis demo guide's OpenAiSpeech (listening half only;
 * ElevenLabs speaks). gpt-transcribe is OpenAI's recommended model; the
 * older transcription models shut down on 2027-02-26.
 */
class OpenAiTranscriber implements SpeechToText
{
    private const URL = 'https://api.openai.com/v1/audio/transcriptions';

    public function __construct(
        private string $key,
        private string $model,
    ) {}

    /** @param  array<int, string>  $words */
    public function transcribe(string $wav, string $lang, array $words = []): ?string
    {
        $fields = [
            'model' => $this->model,
            'response_format' => 'json',
            // Context read before the audio: the names the person is likely to say.
            'prompt' => ($lang === 'ur' ? 'یہ ایک دکان کی سیلز کے بارے میں سوال ہے۔ ' : 'A question about a shop\'s sales. ').implode(', ', $words).'.',
        ];

        // gpt-transcribe takes a list of languages; the older models a single one.
        $languageFields = str_starts_with($this->model, 'gpt-transcribe') ? ['languages[]' => $lang] : ['language' => $lang];

        $response = $this->post($wav, [...$fields, ...$languageFields]);

        // A hint the API does not accept should not cost the person their sentence.
        if ($response->status() === 400) {
            $response = $this->post($wav, ['model' => $this->model, 'response_format' => 'json']);
        }

        if (! $response->successful()) {
            throw new RuntimeException("OpenAI speech to text failed with HTTP {$response->status()}.");
        }

        $text = trim((string) $response->json('text'));

        // Urdu often comes back in Hindi script; the turn rewrites it after answering (UrduScript).
        return $text === '' ? null : $text;
    }

    /** @param  array<string, string>  $fields */
    private function post(string $wav, array $fields)
    {
        try {
            return Http::withToken($this->key)->acceptJson()->timeout(30)
                ->attach('file', $wav, 'speech.wav', ['Content-Type' => 'audio/wav'])
                ->post(self::URL, $fields);
        } catch (RequestException $error) {
            return $error->response;
        }
    }
}
