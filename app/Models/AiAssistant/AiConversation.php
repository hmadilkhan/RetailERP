<?php

namespace App\Models\AiAssistant;

use App\Services\AiAssistant\AssistantTools;
use Illuminate\Database\Eloquent\Model;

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

    /** @return array{options: array<int, string>}|null the buttons under the last reply */
    public function offeredReplies(): ?array
    {
        $offer = collect($this->pendingTools())->last(fn (array $tool) => $tool['name'] === AssistantTools::OFFER_REPLIES);

        return $offer ? AssistantTools::replies($offer['input']) : null;
    }
}
