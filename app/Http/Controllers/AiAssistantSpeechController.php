<?php

namespace App\Http\Controllers;

use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\Speech\SpeechToText;
use App\Services\AiAssistant\Speech\SpeechVocabulary;
use App\Services\AiAssistant\Speech\TextToSpeech;
use App\Services\AiAssistant\Speech\UrduScript;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The AI Sales Assistant's voice (AI.6; ported from the ssis demo guide):
 * one sentence read aloud per request (ElevenLabs), and one recording turned
 * into text (OpenAI). 404 wherever the assistant or the voice is not on.
 */
class AiAssistantSpeechController extends Controller
{
    public function __construct(private AssistantAvailability $availability) {}

    /**
     * A GET, so an <audio> element can point straight at it and start
     * playing on the first bytes while the voice service is still talking.
     */
    public function speak(Request $request): StreamedResponse|JsonResponse
    {
        $this->ensureEnabled();

        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.config('ai_assistant.speech.max_chars')],
            'lang' => ['required', 'in:ur,en'],
        ]);

        $text = trim($data['text']);
        $budget = 'ai-assistant-speech-day:'.(int) session('company_id').':'.now('Asia/Karachi')->toDateString();

        // ElevenLabs bills by character: a daily ceiling per company.
        if (RateLimiter::attempts($budget) + mb_strlen($text) > (int) config('ai_assistant.speech.daily_chars')) {
            return response()->json(['message' => 'Aaj ki awaaz ki had poori ho gayi hai.'], 429);
        }

        try {
            $audio = app(TextToSpeech::class)->open($text, $data['lang']);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['message' => 'Awaaz abhi dastiyab nahi.'], 503);
        }

        RateLimiter::increment($budget, 86400, mb_strlen($text));

        return response()->stream(function () use ($audio) {
            while (! $audio->eof()) {
                echo $audio->read(8192);

                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            }
        }, 200, [
            'Content-Type' => 'audio/mpeg',
            // The same words sound the same: the browser may keep them (fillers play at once).
            'Cache-Control' => 'private, max-age=86400',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** The recording comes as the request body: 16 kHz mono WAV. */
    public function listen(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $request->validate(['lang' => ['required', 'in:ur,en']]);

        $wav = $request->getContent();

        if (strlen($wav) < 44 || ! str_starts_with($wav, 'RIFF') || substr($wav, 8, 4) !== 'WAVE') {
            return response()->json(['message' => 'Recording WAV me bhejein.'], 422);
        }

        if (strlen($wav) > (int) config('ai_assistant.speech.max_audio_bytes')) {
            return response()->json(['message' => 'Recording bahut lambi hai.'], 422);
        }

        try {
            $words = app(SpeechVocabulary::class)->for(AssistantUser::fromSession());
            $text = app(SpeechToText::class)->transcribe($wav, (string) $request->query('lang'), $words);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['message' => 'Abhi sun nahi saki. Dobara bolein.'], 503);
        }

        if ($text !== null && SpeechVocabulary::isEcho($text, $words)) {
            $text = null;
        }

        // Urdu that came back in Hindi script is put in Urdu script now (about a second), so the
        // person's words show in Urdu from the start (user, 2026-12-01: "beech beech me Hindi").
        if ($text !== null && UrduScript::needsConverting($text)) {
            $text = app(UrduScript::class)->convert($text);
        }

        return response()->json(['data' => ['text' => $text]]);
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->availability->forSession() && $this->availability->speech(), 404);
    }
}
