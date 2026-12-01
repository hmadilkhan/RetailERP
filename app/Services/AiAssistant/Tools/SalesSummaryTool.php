<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Totals for a period, compared with the period before or the same dates last year. */
class SalesSummaryTool extends SalesTool
{
    public const NAME = 'sales_summary';

    protected function description(): string
    {
        return 'Sales totals for a period: receipts, gross sales, discount, tax, charges, net sales (the amount billed), average bill, returns, voids and orders booked but not yet delivered, '
            .'with a comparison period (by default the previous month for a month, otherwise the same number of days just before; or the same dates last year) and a split by branch. '
            .'Start with this for any overview question.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'compare' => ['type' => 'string', 'enum' => ['previous', 'last_year', 'none'], 'description' => 'previous (default) = the previous calendar month when the period starts on the 1st of a month (the whole month, or the same days of it), otherwise the same number of days just before; last_year = the same dates a year earlier.'],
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
        $mode = self::choice($input, 'compare', ['previous', 'last_year', 'none'], 'previous');

        $now = $this->period($branches, $from->toDateString(), $to->toDateString(), $basis);
        $result = ['scope' => self::scopeInfo($user, $branches, $from, $to, $basis), ...$now];

        if ($compare = self::comparePeriod($from, $to, $mode)) {
            [$cFrom, $cTo] = $compare;
            $before = $this->period($branches, $cFrom->toDateString(), $cTo->toDateString(), $basis, false);
            $result['compare'] = [
                'label' => self::compareLabel($from, $to, $mode),
                'from' => $cFrom->toDateString(),
                'to' => $cTo->toDateString(),
                'receipts' => $before['sales']['receipts'],
                'net_sales' => $before['sales']['net_sales'],
                'net_after_returns' => $before['net_after_returns'],
                'average_bill' => $before['sales']['average_bill'],
                'discount' => $before['sales']['discount'],
                'change_pct' => [
                    'net_after_returns' => self::change($now['net_after_returns'], $before['net_after_returns']),
                    'receipts' => self::change($now['sales']['receipts'], $before['sales']['receipts']),
                    'average_bill' => self::change((float) $now['sales']['average_bill'], (float) $before['sales']['average_bill']),
                ],
            ];
        }

        if (count($branches) > 1) {
            $byBranch = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis, 'branch');
            $total = array_sum(array_map(fn ($row) => $row['net'] - $row['returns'], $byBranch));
            $result['by_branch'] = collect($byBranch)
                ->map(fn ($row, $id) => [
                    'branch' => ($user->branchNames[(int) $id] ?? "#{$id}")." ({$id})",
                    'net_after_returns' => self::money($row['net'] - $row['returns']),
                    'receipts' => $row['receipts'],
                    'share_pct' => self::pct($row['net'] - $row['returns'], $total),
                ])
                ->sortByDesc('net_after_returns')->values()->take(30)->all();
            $silent = array_diff($branches, array_map('intval', array_keys($byBranch)));
            if ($silent) {
                $result['branches_with_no_sales'] = collect($silent)->map(fn ($id) => $user->branchNames[$id] ?? "#{$id}")->values()->all();
            }
        }

        $result['definitions'] = 'gross_sales = before discount; net_sales = billed to customers after discount, including tax and charges; net_after_returns = net_sales minus web and POS returns. Amounts in rupees.';

        return self::json($result);
    }

    /** @param  array<int, int>  $branches */
    private function period(array $branches, string $from, string $to, string $basis, bool $full = true): array
    {
        $t = $this->sales->totals($branches, $from, $to, $basis)['all']
            ?? ['receipts' => 0, 'gross' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'charges' => 0.0, 'net' => 0.0, 'return_receipts' => 0, 'returns' => 0.0];
        $posReturns = $this->sales->posReturns($branches, $from, $to, $basis);
        $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $netAfter = $t['net'] - $t['returns'] - $posReturns;

        $out = [
            'sales' => [
                'receipts' => $t['receipts'],
                'gross_sales' => self::money($t['gross']),
                'discount' => self::money($t['discount']),
                'discount_pct_of_gross' => self::pct($t['discount'], $t['gross']),
                'tax' => self::money($t['tax']),
                'charges' => self::money($t['charges']),
                'net_sales' => self::money($t['net']),
                'average_bill' => $t['receipts'] ? self::money($t['net'] / $t['receipts']) : null,
            ],
            'returns' => [
                'web_return_receipts' => $t['return_receipts'],
                'web_returns' => self::money($t['returns']),
                'pos_returns' => self::money($posReturns),
            ],
            'net_after_returns' => self::money($netAfter),
            'per_day_average' => self::money($netAfter / max(1, $days)),
        ];

        if ($full) {
            $not = $this->sales->notSales($branches, $from, $to, $basis);
            $out['not_counted_as_sales'] = [
                'voided' => ['receipts' => $not['void']['receipts'], 'amount' => self::money($not['void']['amount'])],
                'booked_not_delivered' => ['receipts' => $not['open']['receipts'], 'amount' => self::money($not['open']['amount']), 'note' => 'Orders still pending / processing / ready / out for delivery; they become sales when delivered.'],
            ];
        }

        return $out;
    }
}
