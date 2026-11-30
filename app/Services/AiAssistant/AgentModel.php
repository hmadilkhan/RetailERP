<?php

namespace App\Services\AiAssistant;

use Closure;

/**
 * The language model behind the AI Sales Assistant (ported from the ssis
 * project's demo guide).
 *
 * Everything crosses this boundary in the model API's wire shape (snake_case
 * keys, content as a list of typed blocks), so the conversation stored in
 * `ai_conversations.messages` does not depend on any SDK's classes.
 *
 * Two things a driver must get right, because PHP arrays hide them:
 * - a tool call with no arguments is stored as an empty array, and has to go
 *   back to the API as a JSON object (`{}`), not a list (`[]`);
 * - every block of an earlier assistant turn goes back as it came, reasoning
 *   blocks and their signatures included.
 */
interface AgentModel
{
    /**
     * One call: the conversation so far in, the assistant's next turn out.
     *
     * @param  array<int, array<string, mixed>>  $system  system text blocks
     * @param  array<int, array<string, mixed>>  $tools  tool definitions
     * @param  array<int, array{role: string, content: array<int, array<string, mixed>>}>  $messages
     * @param  Closure(string): void  $onText  called with each piece of the reply's text as it is written,
     *                                         including the message inside an offer_replies call as it streams
     * @param  (Closure(array{id: string, name: string, input: array<string, mixed>}): void)|null  $onTool
     *                                                                                                      called as each tool call is complete
     */
    public function reply(array $system, array $tools, array $messages, Closure $onText, ?Closure $onTool = null): AgentReply;
}
