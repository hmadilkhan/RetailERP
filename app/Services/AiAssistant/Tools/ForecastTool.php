<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use App\Services\Inventory\DemandForecastService;
use Carbon\CarbonImmutable;

/** Expected sales for the coming days, from the recent weeks' pattern; per product for one branch. */
class ForecastTool extends GrowthTool
{
    public const NAME = 'forecast';

    /** Weeks of history; recent weeks weigh more (half-life in weeks). */
    private const WEEKS = 8;

    private const HALF_LIFE = 2;

    protected function description(): string
    {
        return 'Expected net sales for the next days (7 to 28, starting tomorrow), from the last 8 weeks with recent weeks weighing more and each weekday kept separate, '
            .'with the actual figure for the same number of past days and how far off the same method was on the most recent past days (backtest_error_pct). '
            .'With exactly one branch it also gives the expected daily quantity of the top products (the reorder screen\'s product forecast). '
            .'A forecast is an estimate: always give it as roughly, with its error.';
    }

    protected function properties(): array
    {
        return [
            'branch_ids' => self::periodProperties()['branch_ids'],
            'days' => ['type' => 'integer', 'description' => 'Days ahead, 7 to 28 (default 14).'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $branches = self::branches($user, $input);
        $days = self::int($input, 'days', 14, 7, 28);
        $today = CarbonImmutable::now('Asia/Karachi')->startOfDay();
        $end = $today->subDay();

        // Model fitted on the 8 weeks before yesterday, and (backtest) on the 8 weeks before the last $days.
        $histFrom = $end->subDays(self::WEEKS * 7 + $days - 1);
        $daily = collect($this->sales->totals($branches, $histFrom->toDateString(), $end->toDateString(), 'receipt', 'day'))
            ->map(fn ($t) => $t['net'] - $t['returns'])->all();

        $forecast = $this->predict($daily, $end, $today, $days);
        // predict() starts the day after $start: the backtest covers the last $days days up to yesterday.
        $backtest = $this->predict($daily, $end->subDays($days), $end->subDays($days), $days);
        $actualPast = 0.0;
        for ($d = $end->subDays($days - 1); $d <= $end; $d = $d->addDay()) {
            $actualPast += $daily[$d->toDateString()] ?? 0;
        }

        $byWeekday = [];
        foreach ($forecast['days'] as $date => $amount) {
            $byWeekday[CarbonImmutable::parse($date)->format('l')] = self::money($amount);
        }

        $result = [
            'scope' => [
                'forecast_from' => $today->addDay()->toDateString(),
                'forecast_to' => $today->addDays($days)->toDateString(),
                'days' => $days,
                'history' => $end->subDays(self::WEEKS * 7 - 1)->toDateString().' to '.$end->toDateString().' (receipt date, net after web returns)',
                'branches' => count($branches) === count($user->branchIds) ? 'all '.count($branches).' branches' : collect($branches)->map(fn ($id) => $user->branchNames[$id] ?? "#{$id}")->implode(', '),
            ],
            'expected_net_sales' => self::money($forecast['total']),
            'expected_per_day_average' => self::money($forecast['total'] / $days),
            'expected_by_weekday' => $byWeekday,
            'last_'.$days.'_days_actual' => self::money($actualPast),
            'change_vs_last_days_pct' => self::change($forecast['total'], $actualPast),
            'backtest_error_pct' => $actualPast > 0 ? round(abs($backtest['total'] - $actualPast) / $actualPast * 100, 1) : null,
            'note' => 'Sales of orders delivered later (laundry, delivery) land on the receipt date; holidays and Ramadan are not known to this method.',
        ];

        if (count($branches) === 1) {
            $result['products'] = $this->products($user, $branches[0], $days);
        }

        return self::json($result);
    }

    /**
     * Expected sales for each of the $days days from $start, from the weeks before $end.
     *
     * @param  array<string, float>  $daily  date => net
     * @return array{total: float, days: array<string, float>}
     */
    private function predict(array $daily, CarbonImmutable $end, CarbonImmutable $start, int $days): array
    {
        $expected = [];
        $total = 0.0;

        for ($i = 1; $i <= $days; $i++) {
            $date = $start->addDays($i);
            $sum = $weights = 0.0;

            // The same weekday in each of the last WEEKS weeks up to $end.
            for ($w = 0; $w < self::WEEKS; $w++) {
                $back = $end->subDays(($end->dayOfWeek - $date->dayOfWeek + 7) % 7)->subWeeks($w);
                $weight = 0.5 ** ($w / self::HALF_LIFE);
                $sum += ($daily[$back->toDateString()] ?? 0) * $weight;
                $weights += $weight;
            }

            $expected[$date->toDateString()] = $weights ? $sum / $weights : 0;
            $total += $expected[$date->toDateString()];
        }

        return ['total' => $total, 'days' => $expected];
    }

    /** The reorder screen's product forecast (DemandForecastService) for one branch: top 15 by quantity. */
    private function products(AssistantUser $user, int $branchId, int $days): array
    {
        $data = app(DemandForecastService::class)->forecast($branchId, $days);
        $top = collect($data['rates'])->filter(fn ($r) => $r['daily'] > 0)->sortByDesc('daily')->take(15);
        $names = $this->growth->products($top->keys()->all(), $user->companyId);

        return [
            'rows' => $top->map(fn ($r, $id) => [
                'product' => $names[$id]['name'] ?? "#{$id}",
                'per_day_qty' => round($r['daily'], 2),
                'next_'.$days.'_days_qty' => round($r['daily'] * $days, 1),
                'trend' => $r['trend'],
            ])->values()->all(),
            'accuracy' => $data['accuracy'],
            'note' => 'Quantities include ingredients used by recipe products. trend: up / down / new.',
        ];
    }
}
