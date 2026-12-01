<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Which products (or departments) grew or fell most between two periods. */
class ProductMoversTool extends SalesTool
{
    public const NAME = 'product_movers';

    protected function description(): string
    {
        return 'Compares item sales between a period and a comparison period (by default the previous month for a month, otherwise the same number of days just before; or the same dates last year, or dates you give): '
            .'the products (or departments) whose sales amount rose most and fell most, with both amounts and quantities, plus what sold only in one of the two periods. '
            .'Use for "kya zyada bik raha hai / kya kam ho gaya".';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'compare' => ['type' => 'string', 'enum' => ['previous', 'last_year'], 'description' => 'previous (default) = the previous calendar month when the period starts on the 1st of a month (the whole month, or the same days of it), otherwise the same number of days just before; last_year = the same dates a year earlier.'],
            'compare_from' => ['type' => 'string', 'description' => 'Optional comparison period start, YYYY-MM-DD.'],
            'compare_to' => ['type' => 'string', 'description' => 'Optional comparison period end, YYYY-MM-DD.'],
            'group' => ['type' => 'string', 'enum' => ['product', 'department', 'sub_department'], 'description' => 'product (default), department or sub_department.'],
            'limit' => ['type' => 'integer', 'description' => 'Rows in each list, 1 to 25 (default 10).'],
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
        $group = self::choice($input, 'group', ['product', 'department', 'sub_department'], 'product');
        $limit = self::int($input, 'limit', 10, 1, 25);

        if (filled($input['compare_from'] ?? null) || filled($input['compare_to'] ?? null)) {
            [$cFrom, $cTo] = self::range($input, 'compare_from', 'compare_to');
        } else {
            [$cFrom, $cTo] = self::comparePeriod($from, $to, self::choice($input, 'compare', ['previous', 'last_year'], 'previous'));
        }

        $now = collect($this->sales->items($branches, $from->toDateString(), $to->toDateString(), $basis, $group))->keyBy('id');
        $before = collect($this->sales->items($branches, $cFrom->toDateString(), $cTo->toDateString(), $basis, $group))->keyBy('id');

        $rows = $now->keys()->merge($before->keys())->unique()->map(function ($id) use ($now, $before) {
            $a = $before->get($id);
            $b = $now->get($id);

            return [
                'name' => ($b ?? $a)['name'],
                'department' => ($b ?? $a)['department'],
                'amount_before' => round($a['amount'] ?? 0),
                'amount_now' => round($b['amount'] ?? 0),
                'qty_before' => $a['qty'] ?? 0,
                'qty_now' => $b['qty'] ?? 0,
                'change' => round(($b['amount'] ?? 0) - ($a['amount'] ?? 0)),
                'change_pct' => self::change((float) ($b['amount'] ?? 0), (float) ($a['amount'] ?? 0)),
            ];
        });

        $both = $rows->filter(fn ($row) => $row['amount_before'] > 0 && $row['amount_now'] > 0);
        $clean = fn ($list) => $list->values()->take($limit)->map(fn ($row) => array_filter($row, fn ($v) => $v !== null))->all();

        return self::json([
            'scope' => self::scopeInfo($user, $branches, $from, $to, $basis) + ['group' => $group],
            'compared_with' => ['from' => $cFrom->toDateString(), 'to' => $cTo->toDateString()],
            'item_sales' => ['now' => self::money($now->sum('amount')), 'before' => self::money($before->sum('amount')), 'change_pct' => self::change((float) $now->sum('amount'), (float) $before->sum('amount'))],
            'rose_most' => $clean($both->filter(fn ($row) => $row['change'] > 0)->sortByDesc('change')),
            'fell_most' => $clean($both->filter(fn ($row) => $row['change'] < 0)->sortBy('change')),
            'sold_only_now' => ['count' => $rows->filter(fn ($row) => $row['amount_before'] <= 0 && $row['amount_now'] > 0)->count(),
                'top' => $clean($rows->filter(fn ($row) => $row['amount_before'] <= 0 && $row['amount_now'] > 0)->sortByDesc('amount_now'))],
            'sold_only_before' => ['count' => $rows->filter(fn ($row) => $row['amount_before'] > 0 && $row['amount_now'] <= 0)->count(),
                'top' => $clean($rows->filter(fn ($row) => $row['amount_before'] > 0 && $row['amount_now'] <= 0)->sortByDesc('amount_before'))],
        ]);
    }
}
