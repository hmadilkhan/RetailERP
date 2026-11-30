<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Where discount goes: by cashier, terminal, branch, day, sales person or payment mode. */
class DiscountAnalysisTool extends SalesTool
{
    public const NAME = 'discount_analysis';

    private const BY = ['user', 'terminal', 'branch', 'day', 'weekday', 'sales_person', 'payment_mode'];

    protected function description(): string
    {
        return 'Discounts for a period split one way: by user (the cashier who rang it up), terminal, branch, day, weekday, sales_person or payment_mode. '
            .'Each row: receipts, receipts with a discount, discount amount, discount as % of gross, average discount on a discounted receipt, and receipts discounted 30% or more. '
            .'Use to find discount leakage (one cashier or till giving far more than the rest).';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'by' => ['type' => 'string', 'enum' => self::BY, 'description' => 'user (default), terminal, branch, day, weekday, sales_person or payment_mode.'],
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
        $by = self::choice($input, 'by', self::BY, 'user');

        if ($by === 'day' && $from->diffInDays($to) + 1 > 62) {
            throw new ToolRefused('By day at most 62 days; use weekday or a shorter period.');
        }

        $totals = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis, $by);
        $names = $this->sales->names($by, array_keys($totals), $user);
        $all = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis)['all'] ?? null;

        $rows = collect($totals)->map(function ($t, $key) use ($by, $names) {
            $key = (string) $key;

            return [
                'key' => $key,
                $by => match (true) {
                    in_array($by, ['day'], true) => $key,
                    ($key === '' || $key === '0') && $by !== 'weekday' => 'Not set',
                    default => ($names[$key] ?? "#{$key}").(in_array($by, ['branch', 'terminal', 'user'], true) ? " ({$key})" : ''),
                },
                'receipts' => $t['receipts'],
                'discounted_receipts' => $t['discounted'] ?? 0,
                'discount' => self::money($t['discount']),
                'discount_pct_of_gross' => self::pct($t['discount'], $t['gross']),
                'average_discount_when_given' => ($t['discounted'] ?? 0) ? self::money($t['discount'] / $t['discounted']) : null,
                'receipts_discounted_30pct_or_more' => $t['heavy'] ?? 0,
                'gross' => self::money($t['gross']),
            ];
        });

        $rows = in_array($by, ['day', 'weekday'], true) ? $rows->sortBy('key') : $rows->sortByDesc('discount');

        return self::json([
            'scope' => [...self::scopeInfo($user, $branches, $from, $to, $basis), 'by' => $by],
            'overall' => $all ? [
                'discount' => self::money($all['discount']),
                'discount_pct_of_gross' => self::pct($all['discount'], $all['gross']),
                'discounted_receipts_pct' => self::pct($all['discounted'] ?? 0, $all['receipts']),
                'receipts_discounted_30pct_or_more' => $all['heavy'] ?? 0,
            ] : null,
            'rows' => $rows->values()->take(40)->map(fn ($row) => array_diff_key($row, ['key' => 1]))->all(),
        ]);
    }
}
