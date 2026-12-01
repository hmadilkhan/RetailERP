<?php

namespace App\Services\AiAssistant;

use App\Models\AiAssistant\AiConversation;
use App\Models\AiAssistant\AiAssistantSetting;
use App\Services\AiAssistant\Speech\UrduScript;
use App\Services\AiAssistant\Tools\ToolRefused;
use App\Services\AiAssistant\Tools\ToolRegistry;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One step of a chat with the assistant (ported from the ssis demo guide's
 * RunDemoAgentTurn, read-only tools only).
 *
 * What the person typed goes to the model. When the model calls data tools
 * they run here and their answers go straight back to it, in the same step,
 * up to max_tool_rounds. The turn ends with offer_replies (message + follow-up
 * buttons) or plain text.
 *
 * Hostinger kills a request at about 120 s, so no new model call starts after
 * request_budget_seconds: the answered tools are saved, a `continue` event
 * tells the browser to ask for the next step, and that step carries on from
 * the saved results.
 *
 * The conversation is saved after each model answer: a failed call leaves it
 * as it was, and the browser can send the same thing again.
 */
class RunAssistantTurn
{
    public const REFUSED = 'Sorry, is mein main madad nahi kar sakti. Sales ke baare mein kuch poochna ho to batayein.';

    public function __construct(
        private AgentModel $model,
        private AssistantPrompt $prompt,
        private AssistantTools $tools,
        private ToolRegistry $registry,
        private AssistantAvailability $availability,
    ) {}

    /**
     * @param  array{text?: ?string, continue?: bool, date_basis?: ?string, voice?: ?string}  $input
     * @param  Closure(string, array<string, mixed>): void  $emit  sends an event to the browser as it happens
     */
    public function handle(AiConversation $conversation, AssistantUser $user, array $input, Closure $emit, ?float $startedAt = null): void
    {
        $startedAt ??= microtime(true);
        $text = isset($input['text']) ? trim((string) $input['text']) : '';
        $text = $text === '' ? null : Str::limit($text, (int) config('ai_assistant.max_message_chars'), '…');

        $maxRounds = (int) config('ai_assistant.max_tool_rounds');
        $rounds = $text === null ? $conversation->toolRounds() + 1 : 0;
        $content = $this->incoming($conversation, $user, $text, $input, $rounds > $maxRounds);
        // Where the person's message lands in the stored conversation (for the Urdu script rewrite).
        $theirs = count($conversation->messages ?? []);
        $system = $this->prompt->system($user);
        $definitions = $this->tools->definitions($user);
        $first = true;
        $reply = null;
        $offer = null;
        // Text from a later model call in this step starts a paragraph of its own.
        $wrote = false;

        while (true) {
            $overLimit = $rounds > $maxRounds;
            $newCall = true;

            $messages = $conversation->messages ?? [];
            $messages[] = ['role' => 'user', 'content' => $content];

            $reply = $this->model->reply(
                $system,
                $definitions,
                $messages,
                function (string $delta) use ($emit, &$wrote, &$newCall) {
                    if ($newCall && $wrote && trim($delta) !== '') {
                        $delta = "\n\n".ltrim($delta);
                    }
                    if (trim($delta) !== '') {
                        $newCall = false;
                        $wrote = true;
                    }
                    $emit('text', ['delta' => $delta]);
                },
                // A status line in the chat while a data tool's call is complete and about to run.
                function (array $tool) use ($emit, $overLimit) {
                    if (! $overLimit && ! in_array($tool['name'], [AssistantTools::OFFER_REPLIES, AssistantTools::SHOW_CHART, AssistantTools::SHOW_TABLE], true)) {
                        $emit('tool', ['name' => $tool['name']]);
                    }
                },
            );

            // A refused or empty turn is replaced by a line of our own, so the
            // stored conversation never holds a turn the model would not accept back.
            if ($reply->wasRefused() || $reply->content === []) {
                $reply = new AgentReply([['type' => 'text', 'text' => self::REFUSED]], 'end_turn');
                $emit('reset', []);
                $emit('text', ['delta' => self::REFUSED]);
            }

            $messages[] = ['role' => 'assistant', 'content' => $reply->content];
            $calls = $reply->toolUses();
            $live = $calls !== [] && $reply->stopReason === 'tool_use' && ! $overLimit;

            // Every tool the model called is owed an answer on the next call.
            $state = $calls === [] ? null : ['pending' => $calls, 'rounds' => $rounds];

            if ($live) {
                $state = $this->runTools($user, $calls, $state, $emit);
            }

            $conversation->messages = $messages;
            $conversation->state = $state;
            // The person's own messages count; tool rounds do not.
            $conversation->turns += $first && $text !== null ? 1 : 0;
            $conversation->save();
            $first = false;

            $offer = collect($calls)->last(fn (array $call) => $call['name'] === AssistantTools::OFFER_REPLIES);
            $lookups = array_filter($calls, fn (array $call) => $call['name'] !== AssistantTools::OFFER_REPLIES);

            if (! $live || $lookups === [] || $offer !== null) {
                break;
            }

            $rounds++;

            // Out of time for another model call in this request.
            if (microtime(true) - $startedAt > (int) config('ai_assistant.request_budget_seconds')) {
                $conversation->state = [...$state, 'rounds' => $rounds - 1, 'continue' => true];
                $conversation->save();
                $emit('continue', []);
                $emit('done', []);

                return;
            }

            $content = $this->incoming($conversation, $user, null, [], $rounds > $maxRounds);
        }

        // The offer's message is the answer; it streamed out of the call as it
        // was written, and is sent whole only if it did not.
        if ($offer) {
            $message = AssistantTools::message($offer['input']);

            if ($message !== '' && ! $reply->messageStreamed) {
                $emit('text', ['delta' => (trim($reply->text()) !== '' ? "\n\n" : '').$message]);
            }

            if (($replies = AssistantTools::replies($offer['input']))['options'] !== []) {
                $emit('replies', $replies);
            }
        }

        if ($text !== null && ($input['voice'] ?? null) === 'ur') {
            $this->rewriteScript($conversation, $theirs, $text, $emit);
        }

        $emit('done', []);
    }

    /**
     * Speech-to-text often writes spoken Urdu in Hindi script. The model has
     * already answered it as it came; now the chat and the stored
     * conversation get it in Urdu script. Done last, so it never holds up
     * the answer (ssis measured 0.75–1.5 s for the rewrite).
     *
     * @param  Closure(string, array<string, mixed>): void  $emit
     */
    private function rewriteScript(AiConversation $conversation, int $index, string $text, Closure $emit): void
    {
        if (! UrduScript::needsConverting($text)) {
            return;
        }

        $rewritten = app(UrduScript::class)->convert($text);
        $messages = $conversation->messages;

        if ($rewritten === $text || ! isset($messages[$index]['content'])) {
            return;
        }

        foreach ($messages[$index]['content'] as $i => $block) {
            if (($block['type'] ?? '') === 'text' && ($block['text'] ?? null) === $text) {
                $messages[$index]['content'][$i]['text'] = $rewritten;
            }
        }

        $conversation->messages = $messages;
        $conversation->save();

        $emit('heard', ['text' => $rewritten]);
    }

    /**
     * Runs the turn's data tools; each answer waits in the state for the next call.
     *
     * @param  array<int, array{id: string, name: string, input: array<string, mixed>}>  $calls
     * @param  array<string, mixed>  $state
     * @param  Closure(string, array<string, mixed>): void  $emit
     * @return array<string, mixed>
     */
    private function runTools(AssistantUser $user, array $calls, array $state, Closure $emit): array
    {
        foreach ($calls as $call) {
            if ($call['name'] === AssistantTools::OFFER_REPLIES) {
                continue;
            }

            // A table is drawn in the browser at once; the model only hears that it was shown.
            if ($call['name'] === AssistantTools::SHOW_TABLE) {
                $table = AssistantTools::table($call['input']);

                if ($table) {
                    $emit('table', $table);
                }

                $state['answered'][$call['id']] = $table
                    ? ['content' => 'Table shown to the person under your message.', 'is_error' => false]
                    : ['content' => 'Table not drawn: it needs at least 2 columns and one row.', 'is_error' => true];

                continue;
            }

            // A chart is drawn in the browser at once; the model only hears that it was shown.
            if ($call['name'] === AssistantTools::SHOW_CHART) {
                $chart = AssistantTools::chart($call['input']);

                if ($chart) {
                    $emit('chart', $chart);
                }

                $state['answered'][$call['id']] = $chart
                    ? ['content' => 'Chart shown to the person under your message.', 'is_error' => false]
                    : ['content' => 'Chart not drawn: it needs at least 2 labels and one series of numbers.', 'is_error' => true];

                continue;
            }

            $tool = $this->registry->find($call['name']);

            [$result, $error] = $this->guarded(fn () => match (true) {
                $tool === null => throw new ToolRefused("There is no tool called {$call['name']}."),
                ! $tool->allows($user) => throw new ToolRefused("This login may not use {$call['name']}."),
                default => $tool->run($user, $call['input']),
            });

            $state['answered'][$call['id']] = [
                'content' => Str::limit((string) ($error ?? $result), 20000, '… [cut]'),
                'is_error' => $error !== null,
            ];
        }

        return $state;
    }

    /**
     * Runs a tool; what goes wrong becomes a reason for the model.
     *
     * @return array{0: mixed, 1: ?string} the result, or the reason it failed
     */
    private function guarded(Closure $work): array
    {
        try {
            return [$work(), null];
        } catch (ToolRefused $refused) {
            return [null, $refused->getMessage()];
        } catch (ValidationException $invalid) {
            return [null, collect($invalid->errors())->flatten()->implode(' ')];
        } catch (Throwable $error) {
            report($error);

            return [null, 'The lookup failed on the server. Try a shorter period or fewer branches, or tell the person it could not be read.'];
        }
    }

    /**
     * The user turn: an answer for every tool call still owed one, then a note
     * (time, date basis) and what the person typed.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    private function incoming(AiConversation $conversation, AssistantUser $user, ?string $text, array $input, bool $overLimit): array
    {
        $answered = $conversation->answered();
        $content = [];

        foreach ($conversation->pendingTools() as $call) {
            if ($call['name'] === AssistantTools::OFFER_REPLIES) {
                $content[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'content' => 'Shown with your message.', 'is_error' => false];

                continue;
            }

            $content[] = isset($answered[$call['id']])
                ? ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'content' => $answered[$call['id']]['content'], 'is_error' => $answered[$call['id']]['is_error']]
                : ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'content' => 'Not run: the person wrote again before this ran.', 'is_error' => true];
        }

        if ($overLimit) {
            $content[] = ['type' => 'text', 'text' => 'You have called the data tools several times in a row. Answer the person now with what you have, without calling another data tool.'];
        }

        if ($text !== null) {
            // The first message of a chat that took over from a full one.
            $carried = ($conversation->messages ?? []) === [] ? ($conversation->state['carried'] ?? null) : null;

            if (filled($carried)) {
                $content[] = [
                    'type' => 'text',
                    'text' => "[The person's previous chat reached its length limit and this one carries on from it. It ended like this:\n{$carried}\nContinue naturally; do not greet them again or mention the limit.]",
                ];
            }

            $basis = in_array($input['date_basis'] ?? null, AiAssistantSetting::DATE_BASES, true)
                ? $input['date_basis']
                : $this->availability->dateBasis($user->companyId);
            $now = CarbonImmutable::now('Asia/Karachi');

            $voice = match ($input['voice'] ?? null) {
                'ur' => ' They are talking by voice: what they say reaches you as speech-to-text (Urdu may arrive in Hindi script; read it as Urdu), and your message is read aloud by an Urdu voice that reads Urdu script: write the message in Urdu script, short (see Voice).',
                'en' => ' They are talking by voice: what they say reaches you as speech-to-text, and your message is read aloud by an English voice: keep it short (see Voice).',
                default => '',
            };

            $content[] = ['type' => 'text', 'text' => TranscriptView::MARKER."{$now->format('D j M Y, H:i')} Pakistan time. Date basis selected in the chat: {$basis}.{$voice}]"];
            $content[] = ['type' => 'text', 'text' => $text];
        }

        return $content;
    }
}
