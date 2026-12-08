<?php

namespace App\Console\Commands;

use App\Services\Website\ProductScheduleService;
use Illuminate\Console\Command;

class WebsiteProductScheduleCommand extends Command
{
    protected $signature = 'app:website-product-schedule';

    protected $description = 'Show / hide website products and deals according to their timing';

    /**
     * State-based: har run pe "abhi kya hona chahiye" dekh kar rows theek karta hai,
     * is liye der se chale (schedule:run ke baaqi events) ya ek minute chhoot jaye to bhi theek.
     */
    public function handle(ProductScheduleService $schedule)
    {
        $result = $schedule->sync();

        if ($result['shown'] || $result['hidden']) {
            $this->info('[' . now()->format('H:i') . "] Website timing: shown {$result['shown']}, hidden {$result['hidden']} rows");
        }

        return self::SUCCESS;
    }
}
