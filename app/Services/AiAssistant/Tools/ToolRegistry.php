<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/**
 * The assistant's data tools (all read-only). AI.2 / AI.3 add the sales
 * tools to TOOLS; tests bind their own registry.
 */
class ToolRegistry
{
    /** @var array<int, class-string<Tool>> */
    public const TOOLS = [];

    /** @param  array<int, class-string<Tool>>|null  $classes */
    public function __construct(private ?array $classes = null) {}

    public function find(string $name): ?Tool
    {
        $class = collect($this->classes ?? self::TOOLS)->first(fn (string $class) => $class::NAME === $name);

        return $class ? app($class) : null;
    }

    /**
     * Definitions of the tools this login may use: the model is not offered
     * what the person could not see themselves.
     *
     * @return array<int, array<string, mixed>>
     */
    public function definitionsFor(AssistantUser $user): array
    {
        return collect($this->classes ?? self::TOOLS)
            ->map(fn (string $class) => app($class))
            ->filter(fn (Tool $tool) => $tool->allows($user))
            ->map(fn (Tool $tool) => $tool->definition())
            ->values()
            ->all();
    }
}
