<?php

namespace App\Models\AiAssistant;

use App\Services\AiAssistant\AssistantTools;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One person's chat with the AI Sales Assistant. A person has at most one
 * open conversation; "New chat" ends it and the next message starts another.
 *
 * `messages` is kept in the model API's wire shape and only ever appended to.
 * `state` holds what the last turn left open:
 *   pending  — the tool calls of the last assistant turn (each is owed a tool_result)
 *   answered — results already worked out on the server, by tool call id
 *   rounds   — tool rounds since the person last wrote
 *   carried  — recap of a full chat this one took over from
 */
class AiConversation extends Model
{
    protected $fillable = ['company_id', 'user_id', 'messages', 'state', 'turns', 'ended_at'];

    protected $attributes = ['messages' => '[]', 'turns' => 0];

    protected $casts = [
        'messages' => 'array',
        'state' => 'array',
        'ended_at' => 'datetime',
    ];

    /** @return array<int, array{id: string, name: string, input: array<string, mixed>}> */
    public function pendingTools(): array
    {
        return $this->state['pending'] ?? [];
    }

    /** @return array<string, array{content: string, is_error: bool}> */
    public function answered(): array
    {
        return $this->state['answered'] ?? [];
    }

    public function toolRounds(): int
    {
        return (int) ($this->state['rounds'] ?? 0);
    }

    /**
     * The turn stopped part-way (the request ran out of time): its lookups are
     * answered and the browser should ask for the next step.
     */
    public function waitsToContinue(): bool
    {
        return (bool) ($this->state['continue'] ?? false);
    }

    /**
     * The browser owes the results of page tools (navigate, highlight, click,
     * read_page) the assistant asked it to run. Deferred: the turn already
     * ended with a message, and the results only need recording; otherwise
     * they are the next step of the turn.
     */
    public function waitsForPage(): bool
    {
        return ($this->state['browser']['ids'] ?? []) !== [];
    }

    public function pageDeferred(): bool
    {
        return (bool) ($this->state['browser']['deferred'] ?? false);
    }

    /**
     * Keeps the browser's results of a deferred turn's page tools; they go to
     * the model with the person's next message.
     *
     * @param  array<int, array{id: string, content: string, is_error?: bool}>  $results
     */
    public function recordPageResults(array $results): void
    {
        $state = $this->state ?? [];
        $owed = $state['browser']['ids'] ?? [];

        foreach ($results as $result) {
            if (in_array($result['id'] ?? null, $owed, true)) {
                $state['answered'][$result['id']] = [
                    'content' => Str::limit((string) $result['content'], (int) config('ai_assistant.max_snapshot_chars', 7000), '… [cut]'),
                    'is_error' => (bool) ($result['is_error'] ?? false),
                ];
            }
        }

        unset($state['browser']);
        $this->state = $state;
        $this->save();
    }

    /** @return array{options: array<int, string>}|null the buttons under the last reply */
    public function offeredReplies(): ?array
    {
        $offer = collect($this->pendingTools())->last(fn (array $tool) => $tool['name'] === AssistantTools::OFFER_REPLIES);

        return $offer ? AssistantTools::replies($offer['input']) : null;
    }
}
