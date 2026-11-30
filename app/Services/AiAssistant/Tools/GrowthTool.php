<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\GrowthInsightService;
use App\Services\AiAssistant\SalesInsightService;

/** A sales tool that also reads the growth queries (AI.3). */
abstract class GrowthTool extends SalesTool
{
    public function __construct(
        SalesInsightService $sales,
        AssistantAvailability $availability,
        protected GrowthInsightService $growth,
    ) {
        parent::__construct($sales, $availability);
    }
}
