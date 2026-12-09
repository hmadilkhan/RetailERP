<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/**
 * The assistant's data tools (all read-only). AI.2 / AI.3 add the sales
 * tools to TOOLS; tests bind their own registry.
 */
class ToolRegistry
{
    /** @var array<int, class-string<Tool>> AI.2 overview tools, AI.3 growth tools, AI.7 lookups */
    public const TOOLS = [
        SalesSummaryTool::class,
        SalesTrendTool::class,
        SalesBreakdownTool::class,
        TopProductsTool::class,
        ProductMoversTool::class,
        BasketPairsTool::class,
        CustomerInsightTool::class,
        DiscountAnalysisTool::class,
        StockSignalsTool::class,
        ForecastTool::class,
        MarginTool::class,
        // AI.7 lookups
        FindOrdersTool::class,
        OrderDetailTool::class,
        CustomerLookupTool::class,
        ProductLookupTool::class,
        ShiftStatusTool::class,
    ];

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
