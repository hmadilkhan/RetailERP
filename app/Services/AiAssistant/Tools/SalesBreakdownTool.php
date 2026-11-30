<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Sales split one way: branch, terminal, payment mode, order mode, POS vs website, hour, weekday or sales person. */
class SalesBreakdownTool extends SalesTool
{
    public const NAME = 'sales_breakdown';

    private const BY = ['branch', 'terminal', 'payment_mode', 'order_mode', 'channel', 'hour', 'weekday', 'sales_person'];

    protected function description(): string
    {
        return 'Sales for a period split one way: by branch, terminal (till), payment_mode (cash, card, credit...), order_mode (take away, delivery, dine in...), channel (POS vs website), '
            .'hour of the day, weekday, or sales_person. Each row: receipts, net sales after web returns, share of the total, average bill, discount. '
            .'Hour and weekday rows also give the average per day, so slow and busy times can be compared fairly.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'by' => ['type' => 'string', 'enum' => self::BY],
        ];
    }

    protected function required(): array
    {
        return ['from', 'to', 'by'];
    }

    public function run(AssistantUser $user, array $input): string
    {
        [$from, $to] = self::range($input);
        $branches = self::branches($user, $input);
        $basis = $this->basis($user, $input);
        $by = self::choice($input, 'by', self::BY);

        if ($by === null) {
            throw new ToolRefused('by is required: '.implode(', ', self::BY).'.');
        }

        $totals = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis, $by);

        // A weekday in the period with no sales at all (closed that day) is a row too.
        if ($by === 'weekday') {
            foreach (array_keys($this->weekdayCounts($from, $to)) as $dow) {
                $totals[$dow] ??= ['receipts' => 0, 'gross' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'charges' => 0.0, 'net' => 0.0, 'return_receipts' => 0, 'returns' => 0.0];
            }
        }
        $names = $this->sales->names($by, array_keys($totals), $user);
        $sum = array_sum(array_map(fn ($row) => $row['net'] - $row['returns'], $totals));
        $days = $from->diffInDays($to) + 1;
        $weekdays = $by === 'weekday' ? $this->weekdayCounts($from, $to) : [];

        $rows = collect($totals)->map(function ($t, $key) use ($by, $names, $sum, $days, $weekdays) {
            $key = (string) $key; // numeric array keys come back as ints
            $net = $t['net'] - $t['returns'];
            $label = match (true) {
                $by === 'hour' => sprintf('%s:00-%s:59', $key, $key),
                ($key === '' || $key === '0') && in_array($by, ['sales_person', 'order_mode', 'terminal', 'payment_mode'], true) => 'Not set',
                default => ($names[(string) $key] ?? "#{$key}").(in_array($by, ['branch', 'terminal'], true) ? " ({$key})" : ''),
            };
            $row = [
                'key' => (string) $key,
                $by => $label,
                'receipts' => $t['receipts'],
                'net_after_web_returns' => self::money($net),
                'share_pct' => self::pct($net, $sum),
                'average_bill' => $t['receipts'] ? self::money($t['net'] / $t['receipts']) : null,
                'discount' => self::money($t['discount']),
            ];

            if ($by === 'hour') {
                $row['average_per_day'] = self::money($net / $days);
            }

            if ($by === 'weekday') {
                $row['times_in_period'] = $weekdays[(int) $key] ?? 0;
                $row['average_per_that_day'] = self::money($net / max(1, $weekdays[(int) $key] ?? 1));
            }

            return $row;
        });

        $rows = in_array($by, ['hour', 'weekday'], true)
            ? $rows->sortBy('key')->values()
            : $rows->sortByDesc('net_after_web_returns')->values()->take(40);

        return self::json([
            'scope' => [...self::scopeInfo($user, $branches, $from, $to, $basis), 'by' => $by],
            'total_net_after_web_returns' => self::money($sum),
            'rows' => $rows->map(fn ($row) => array_diff_key($row, ['key' => 1]))->all(),
        ]);
    }

    /** @return array<int, int> MySQL DAYOFWEEK (1 = Sunday) => how many times it occurs in the range */
    private function weekdayCounts($from, $to): array
    {
        $counts = [];

        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $dow = $d->dayOfWeek + 1;
            $counts[$dow] = ($counts[$dow] ?? 0) + 1;
        }

        return $counts;
    }
}
