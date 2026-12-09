<?php

namespace App\Http\Controllers;

use App\Models\AiAssistant\AiAssistantSetting;
use App\Models\AiAssistant\AiConversation;
use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\RunAssistantTurn;
use App\Services\AiAssistant\TranscriptView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The AI Sales Assistant's chat (CLAUDE.md AI.1; ported from the ssis demo
 * guide). The widget talks to these three routes; they answer 404 wherever
 * the assistant is not on for the company or this user.
 */
class AiAssistantController extends Controller
{
    public function __construct(private AssistantAvailability $availability) {}

    /** The open chat, for a page that was reloaded in the middle of one. */
    public function show(): JsonResponse
    {
        $this->ensureAllowed();

        $conversation = $this->open();

        return response()->json(['data' => [
            'messages' => $conversation ? TranscriptView::of($conversation) : [],
            'replies' => $conversation?->offeredReplies(),
            'continue' => (bool) $conversation?->waitsToContinue(),
            // Page tools the browser was asked to run and has not answered (AI.7).
            'waits_for_page' => (bool) $conversation?->waitsForPage(),
            'date_basis' => $this->availability->dateBasis((int) session('company_id')),
        ]]);
    }

    /**
     * One step of the chat, answered as a stream of server-sent events:
     * `text` (a piece of the reply), `reset` (discard the pieces so far),
     * `tool` (a data tool is running — for a status line), `replies`
     * (follow-up buttons), `table` / `chart`, `heard` (the person's spoken
     * words in Urdu script), `continue` (send `continue: true` for the next
     * step), `tools` (page tools for the browser to run, then send their
     * `tool_results`), `done`, `error`.
     */
    public function send(Request $request): StreamedResponse|JsonResponse
    {
        $startedAt = microtime(true);
        $this->ensureAllowed();

        $input = $request->validate([
            'text' => ['nullable', 'string', 'max:'.config('ai_assistant.max_message_chars')],
            'continue' => ['nullable', 'boolean'],
            'date_basis' => ['nullable', 'in:'.implode(',', AiAssistantSetting::DATE_BASES)],
            // The person spoke: the reply is read aloud in this language.
            'voice' => ['nullable', 'in:ur,en'],
            // What the browser's page tools found (AI.7), and where the person is.
            'tool_results' => ['nullable', 'array', 'max:10'],
            'tool_results.*.id' => ['required', 'string', 'max:200'],
            'tool_results.*.content' => ['required', 'string', 'max:40000'],
            'tool_results.*.is_error' => ['nullable', 'boolean'],
            'page' => ['nullable', 'array'],
            'page.path' => ['nullable', 'string', 'max:500'],
            'page.title' => ['nullable', 'string', 'max:300'],
        ]);

        $companyId = (int) session('company_id');
        $userId = $this->userId();
        $conversation = $this->open();
        $typed = filled($input['text'] ?? null);

        if (! $typed) {
            $results = $input['tool_results'] ?? [];

            // The page tools of a turn that already answered: their results are
            // kept for the person's next message, and no model call is made.
            if ($results !== [] && $conversation?->waitsForPage() && $conversation->pageDeferred()) {
                $lock = Cache::lock("ai-assistant:{$companyId}:{$userId}", 10);

                if ($lock->get()) {
                    try {
                        $conversation->refresh()->waitsForPage() && $conversation->recordPageResults($results);
                    } finally {
                        $lock->release();
                    }
                }

                return response()->json(['data' => ['recorded' => true]]);
            }

            // Otherwise only a turn waiting for its page tools, or one that
            // stopped for time, carries on without words.
            $carries = ($results !== [] && $conversation?->waitsForPage())
                || (($input['continue'] ?? false) && $conversation?->waitsToContinue());

            if (! $carries) {
                return $this->refuse(422, 'Type a message first.');
            }

            unset($input['text']);
        }

        // One person can send only so many messages a minute.
        $minute = "ai-assistant-minute:{$userId}";

        if (RateLimiter::tooManyAttempts($minute, (int) config('ai_assistant.per_minute'))) {
            return $this->refuse(429, 'Thora ruk kar dobara likhein — ek minute me bahut zyada sawal ho gaye.');
        }

        // The whole company shares one daily ceiling on chat steps.
        $daily = "ai-assistant-day:{$companyId}:".now('Asia/Karachi')->toDateString();

        if (RateLimiter::tooManyAttempts($daily, $this->availability->dailyCalls($companyId))) {
            return $this->refuse(429, 'Aaj ki AI assistant ki had poori ho gayi hai. Kal dobara koshish karein.');
        }

        // One step at a time per person: a double click must not send the
        // same conversation to the model twice.
        $lock = Cache::lock("ai-assistant:{$companyId}:{$userId}", 130);

        if (! $lock->get()) {
            return $this->refuse(409, 'Pichle sawal ka jawab abhi aa raha hai.');
        }

        RateLimiter::hit($minute, 60);
        RateLimiter::hit($daily, 86400);

        $full = $conversation && $conversation->turns >= (int) config('ai_assistant.max_turns');

        // A message to a full chat is not refused: the chat is closed and the
        // message opens the next one, which is told how the last one ended.
        if ($full && $typed) {
            $conversation->update(['ended_at' => now()]);
            $conversation = AiConversation::create([
                'company_id' => $companyId,
                'user_id' => $userId,
                'state' => ['carried' => self::recap($conversation)],
            ]);
        }

        $conversation ??= AiConversation::create(['company_id' => $companyId, 'user_id' => $userId]);

        // Fixed now, while the session is at hand: the stream runs after it closes.
        $user = AssistantUser::fromSession();
        $turn = app(RunAssistantTurn::class);

        return response()->stream(function () use ($turn, $conversation, $user, $input, $lock, $startedAt) {
            // A browser that leaves mid-reply must not kill the request: the
            // reply is still saved and the lock released.
            ignore_user_abort(true);

            $emit = function (string $event, array $data): void {
                echo "event: {$event}\n", 'data: '.json_encode((object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";

                // Live PHP has output_buffering 4096: push each event through it.
                if (ob_get_level() > 0) {
                    ob_flush();
                }

                flush();
            };

            try {
                $turn->handle($conversation, $user, $input, $emit, $startedAt);
            } catch (Throwable $error) {
                // The headers are gone by now, so the failure travels as an
                // event. Nothing was saved: the browser can send it again.
                report($error);

                $emit('error', ['message' => 'Abhi jawab nahi mil saka. Dobara koshish karein.']);
            } finally {
                $lock->release();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            // Proxies that honour it must not hold the reply back (LiteSpeed streams without it too).
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** "New chat": the open conversation is closed, not deleted. */
    public function destroy(): JsonResponse
    {
        $this->ensureAllowed();

        $this->open()?->update(['ended_at' => now()]);

        return response()->json(['data' => ['messages' => [], 'replies' => null, 'continue' => false]]);
    }

    private function open(): ?AiConversation
    {
        return AiConversation::where('company_id', (int) session('company_id'))
            ->where('user_id', $this->userId())
            ->whereNull('ended_at')
            ->latest('id')
            ->first();
    }

    private function userId(): int
    {
        return (int) (auth()->id() ?? session('userid'));
    }

    /** The last few exchanges of a chat, as plain lines for the next one. */
    private static function recap(AiConversation $conversation): string
    {
        return collect(TranscriptView::of($conversation))
            ->filter(fn (array $entry) => $entry['text'] !== '')
            ->take(-6)
            ->map(fn (array $entry) => ($entry['role'] === 'user' ? 'Person: ' : 'You: ').Str::limit($entry['text'], 400, '…'))
            ->implode("\n");
    }

    private function ensureAllowed(): void
    {
        abort_unless($this->availability->forSession(), 404);
    }

    private function refuse(int $status, string $message): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
