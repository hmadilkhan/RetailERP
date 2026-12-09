<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use App\Services\Inventory\ExpiryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Stock that costs sales or ties up money: sellers out of stock, stock running low, slow movers, expiry. */
class StockSignalsTool extends GrowthTool
{
    public const NAME = 'stock_signals';

    protected function description(): string
    {
        return 'Stock problems that cost sales or tie up money, per branch, from current stock and the last sales_days of sales (ending today): '
            .'products that sold but are out of stock now (lost sales), products that will run out within 7 days at their pace, '
            .'slow movers (stock on hand but no sale in sales_days, with its value at cost), and stock expired or expiring within 30 days. '
            .'stock_tracking says whether the business keeps real stock at all (services such as laundry, and placeholder stock, do not). '
            .'For a business that sells services (About the business) it reports no stock: there is none to run out.';
    }

    protected function properties(): array
    {
        return [
            'branch_ids' => self::periodProperties()['branch_ids'],
            'sales_days' => ['type' => 'integer', 'description' => 'Days of sales to judge by, 14 to 90 (default 30).'],
            'limit' => ['type' => 'integer', 'description' => 'Rows in each list, 1 to 25 (default 10).'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $branches = self::branches($user, $input);

        // A laundry's "Blanket" is a washing service: its stock figure means nothing.
        if ($this->availability->sellsServices($user->companyId)) {
            return self::json([
                'stock_applies' => false,
                'note' => 'This business sells services (see About the business): its items are services, not goods, so there is no stock to run out, sit unsold or expire, '
                    .'whatever stock figures the system holds for them. Do not report stock levels or call an item low / out of stock; say stock does not apply here. '
                    .'For demand, use top_products, product_movers or forecast.',
            ]);
        }

        $days = self::int($input, 'sales_days', 30, 14, 90);
        $limit = self::int($input, 'limit', 10, 1, 25);
        $to = CarbonImmutable::now('Asia/Karachi')->startOfDay();
        $from = $to->subDays($days - 1);

        $sold = $this->growth->soldByBranch($branches, $from->toDateString(), $to->toDateString());
        $stock = $this->growth->stock($branches);

        // Products made from a recipe keep their stock in the ingredients, not in themselves.
        $soldIds = array_values(array_unique(array_column($sold, 'product')));
        $recipes = $soldIds ? DB::table('recipy_general')->where('status_id', 1)->whereIn('product_id', $soldIds)->pluck('product_id')->map(fn ($id) => (int) $id)->flip()->all() : [];

        $counts = ['sold_products' => 0, 'in_stock' => 0, 'zero' => 0, 'negative' => 0, 'placeholder' => 0, 'recipe' => 0];
        $out = $low = [];

        foreach ($sold as $key => $s) {
            if ($s['qty'] <= 0) {
                continue;
            }
            $counts['sold_products']++;
            $st = $stock[$key] ?? null;

            if (isset($recipes[$s['product']])) {
                $counts['recipe']++;

                continue;
            }
            if ($st && $st['placeholder']) {
                $counts['placeholder']++;

                continue;
            }

            $qty = $st['qty'] ?? 0.0;
            $daily = $s['qty'] / $days;
            $counts[$qty > 0 ? 'in_stock' : ($qty < 0 ? 'negative' : 'zero')]++;

            if ($qty <= 0) {
                $out[] = [...$s, 'stock' => $qty, 'daily' => $daily];
            } elseif ($qty / $daily < 7) {
                $low[] = [...$s, 'stock' => $qty, 'daily' => $daily, 'days_left' => round($qty / $daily, 1)];
            }
        }

        $slow = collect($stock)->filter(fn ($st) => ! $st['placeholder'] && $st['qty'] > 0 && $st['value'] > 0
            && (($sold[$st['branch'].':'.$st['product']]['qty'] ?? 0) <= 0));

        $ids = array_merge(array_column($out, 'product'), array_column($low, 'product'), $slow->sortByDesc('value')->take($limit)->pluck('product')->all());
        $names = $this->growth->products($ids, $user->companyId);
        $label = fn ($row) => [
            'product' => ($names[$row['product']]['name'] ?? "#{$row['product']}").(isset($names[$row['product']]['code']) ? " ({$names[$row['product']]['code']})" : ''),
            'branch' => $user->branchNames[$row['branch']] ?? "#{$row['branch']}",
        ];
        // The branch with most stock of the same product, to move it from.
        $elsewhere = function ($row) use ($stock) {
            $best = collect($stock)->filter(fn ($st) => $st['product'] === $row['product'] && $st['branch'] !== $row['branch'] && $st['qty'] > 0 && ! $st['placeholder'])->sortByDesc('qty')->first();

            return $best ? ['branch' => $best['branch'], 'qty' => $best['qty']] : null;
        };

        $result = [
            'scope' => [
                'sales_from' => $from->toDateString(), 'sales_to' => $to->toDateString(), 'sales_days' => $days,
                'branches' => count($branches) === count($user->branchIds) ? 'all '.count($branches).' branches' : collect($branches)->map(fn ($id) => $user->branchNames[$id] ?? "#{$id}")->implode(', '),
            ],
            'stock_tracking' => $counts + ['note' => 'Counts are branch + product pairs that sold. recipe = made from ingredients (stock kept there); placeholder = unlimited stock set on the POS. If most are negative or placeholder, the business does not really track stock and these signals mean little. Only POS and website receipts count as sales: a business that bills mostly through customer ledgers (wholesale) shows stock as slow that is in fact sold.'],
            'out_of_stock_but_selling' => collect($out)->sortByDesc('amount')->take($limit)->map(fn ($row) => $label($row) + [
                'sold_qty' => round($row['qty'], 2),
                'sold_amount' => self::money($row['amount']),
                'per_day_amount' => self::money($row['amount'] / $days),
                'stock_now' => round($row['stock'], 2),
                'stock_at_other_branch' => ($e = $elsewhere($row)) ? ($user->branchNames[$e['branch']] ?? "#{$e['branch']}").': '.round($e['qty'], 2) : null,
            ])->values()->all(),
            'running_out_within_7_days' => collect($low)->sortBy('days_left')->take($limit)->map(fn ($row) => $label($row) + [
                'stock_now' => round($row['stock'], 2),
                'sold_per_day' => round($row['daily'], 2),
                'days_left' => $row['days_left'],
            ])->values()->all(),
            'slow_movers' => [
                'count' => $slow->count(),
                'value_at_cost' => self::money($slow->sum('value')),
                'biggest' => $slow->sortByDesc('value')->take($limit)->map(fn ($st) => $label($st) + [
                    'stock' => round($st['qty'], 2),
                    'value_at_cost' => self::money($st['value']),
                ])->values()->all(),
            ],
        ];

        if (ExpiryService::enabled()) {
            $summary = ExpiryService::summary($branches, 30);
            $result['expiry'] = [
                'expired' => ['lots' => $summary['expired']['lots'], 'value_at_cost' => self::money($summary['expired']['value'])],
                'expiring_30_days' => ['lots' => $summary['expiring']['lots'], 'value_at_cost' => self::money($summary['expiring']['value'])],
                'soonest' => ExpiryService::lots($branches, 'expiring', 30)->orderBy('s.expiry_date')->limit(5)
                    ->get(['g.product_name', 's.batch_no', 's.expiry_date', 's.balance', 's.branch_id'])
                    ->map(fn ($lot) => ['product' => $lot->product_name, 'batch' => $lot->batch_no, 'expires' => substr((string) $lot->expiry_date, 0, 10), 'qty' => (float) $lot->balance, 'branch' => $user->branchNames[$lot->branch_id] ?? "#{$lot->branch_id}"])
                    ->all(),
            ];
        }

        return self::json($result);
    }
}
