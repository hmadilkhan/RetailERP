<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use Carbon\CarbonImmutable;

/** Sales over time: by day, week or month. */
class SalesTrendTool extends SalesTool
{
    public const NAME = 'sales_trend';

    private const MAX_DAYS_BY_DAY = 120;

    protected function description(): string
    {
        return 'Sales over time, one row per day, week (starting Monday) or month: receipts, net sales after web returns, average bill. '
            .'Days with no sales are listed with 0. Use for "how did sales move", best and worst days, growth month on month. '
            .'By day at most '.self::MAX_DAYS_BY_DAY.' days; use week or month for longer periods.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'group' => ['type' => 'string', 'enum' => ['day', 'week', 'month'], 'description' => 'day (default), week or month.'],
        ];
    }

    protected function required(): array
    {
        return ['from', 'to'];
    }

    public function run(AssistantUser $user, array $input): string
    {
        [$from, $to] = self::range($input);
        $branches = self::branches($user, $input);
        $basis = $this->basis($user, $input);
        $group = self::choice($input, 'group', ['day', 'week', 'month'], 'day');

        if ($group === 'day' && $from->diffInDays($to) + 1 > self::MAX_DAYS_BY_DAY) {
            throw new ToolRefused('By day at most '.self::MAX_DAYS_BY_DAY.' days; use group week or month.');
        }

        $totals = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis, $group);
        // Orders booked in the period but not delivered yet (laundry, tailoring, delivery): recent
        // periods look low until they are delivered.
        $open = $this->sales->counts($branches, $from->toDateString(), $to->toDateString(), $basis, 'open', $group);
        $rows = [];

        foreach ($this->periods($from, $to, $group) as $key => $label) {
            $t = $totals[$key] ?? null;
            $net = $t ? $t['net'] - $t['returns'] : 0.0;
            $row = [
                'period' => $label,
                'receipts' => $t['receipts'] ?? 0,
                'net_after_web_returns' => self::money($net),
                'average_bill' => ($t['receipts'] ?? 0) ? self::money($t['net'] / $t['receipts']) : null,
            ];

            if (isset($open[$key])) {
                $row['booked_not_delivered'] = ['receipts' => $open[$key]['receipts'], 'amount' => self::money($open[$key]['amount'])];
            }

            $rows[] = $row;
        }

        $withSales = array_values(array_filter($rows, fn ($row) => $row['receipts'] > 0));
        $sum = array_sum(array_column($rows, 'net_after_web_returns'));
        $sorted = collect($withSales)->sortByDesc('net_after_web_returns')->values();

        return self::json([
            'scope' => [...self::scopeInfo($user, $branches, $from, $to, $basis), 'group' => $group],
            'rows' => $rows,
            'summary' => [
                'total_net_after_web_returns' => self::money($sum),
                'average_per_'.$group => self::money($sum / max(1, count($rows))),
                'periods_with_no_sales' => count($rows) - count($withSales),
                'best' => $sorted->first()['period'] ?? null,
                'worst_with_sales' => $sorted->last()['period'] ?? null,
            ],
            'note' => 'POS return-screen refunds are not in these rows (sales_summary shows them). booked_not_delivered = orders of that period still pending / processing; they count as sales only once delivered, so recent periods can look low.',
        ]);
    }

    /** @return array<string, string> group key => label, every period in the range */
    private function periods(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $out = [];

        if ($group === 'month') {
            for ($d = $from->startOfMonth(); $d <= $to; $d = $d->addMonth()) {
                $out[$d->format('Y-m')] = $d->format('Y-m').($d < $from || $d->endOfMonth() > $to ? ' (part)' : '');
            }

            return $out;
        }

        if ($group === 'week') {
            for ($d = $from->startOfWeek(CarbonImmutable::MONDAY); $d <= $to; $d = $d->addWeek()) {
                $out[$d->toDateString()] = 'week of '.$d->toDateString().($d < $from || $d->addDays(6) > $to ? ' (part)' : '');
            }

            return $out;
        }

        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $out[$d->toDateString()] = $d->toDateString().' '.$d->format('D');
        }

        return $out;
    }
}
