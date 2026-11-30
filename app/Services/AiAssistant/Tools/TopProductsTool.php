<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Best and worst sellers by product, department or sub-department. */
class TopProductsTool extends SalesTool
{
    public const NAME = 'top_products';

    protected function description(): string
    {
        return 'Best or worst selling products (or departments / sub-departments) for a period, by amount or quantity, after web returns: qty, amount, share of item sales, receipts it was on. '
            .'Optional department and search filters (part of a name, or an item code). '
            .'Amounts are item line totals before the receipt-level discount; coverage_pct says how much of gross sales the item lines explain (some businesses ring up sales without items). '
            .'bottom lists only items that sold at least once in the period.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'group' => ['type' => 'string', 'enum' => ['product', 'department', 'sub_department'], 'description' => 'product (default), department or sub_department.'],
            'sort' => ['type' => 'string', 'enum' => ['amount', 'qty'], 'description' => 'amount (default) or qty.'],
            'order' => ['type' => 'string', 'enum' => ['top', 'bottom'], 'description' => 'top (default) = best sellers, bottom = weakest sellers.'],
            'limit' => ['type' => 'integer', 'description' => 'Rows, 1 to 50 (default 15).'],
            'department' => ['type' => 'string', 'description' => 'Only this department or sub-department (part of its name).'],
            'search' => ['type' => 'string', 'description' => 'Only products whose name contains this, or with this item code.'],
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
        $sort = self::choice($input, 'sort', ['amount', 'qty'], 'amount');
        $order = self::choice($input, 'order', ['top', 'bottom'], 'top');
        $limit = self::int($input, 'limit', 15, 1, 50);
        $filters = ['department' => mb_substr(trim((string) ($input['department'] ?? '')), 0, 60), 'search' => mb_substr(trim((string) ($input['search'] ?? '')), 0, 60)];

        $items = $this->sales->items($branches, $from->toDateString(), $to->toDateString(), $basis, $group, $filters);
        $lines = array_sum(array_column($items, 'amount'));
        $sold = array_values(array_filter($items, fn ($item) => $item['qty'] > 0 || $item['amount'] > 0));

        $sorted = collect($sold)->sortBy($sort, SORT_REGULAR, $order === 'top')->values()->take($limit);

        $totals = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), $basis)['all'] ?? null;
        $gross = $totals ? $totals['gross'] - $totals['returns'] : 0.0;
        $filtered = $filters['department'] !== '' || $filters['search'] !== '';

        return self::json([
            'scope' => [...self::scopeInfo($user, $branches, $from, $to, $basis), 'group' => $group, 'sort' => $sort, 'order' => $order]
                + array_filter(['department_filter' => $filters['department'], 'search' => $filters['search']]),
            $group.'s_sold' => count($sold),
            'item_lines_amount' => self::money($lines),
            // with a filter the lines are a slice on purpose, so coverage says nothing
            'coverage_pct' => $filtered ? null : self::pct($lines, $gross),
            'rows' => $sorted->map(fn ($item, $i) => array_filter([
                'rank' => $i + 1,
                'name' => $item['name'],
                'code' => $item['code'],
                'department' => $item['department'],
                'qty' => $item['qty'],
                'amount' => self::money($item['amount']),
                'share_pct' => self::pct($item['amount'], $lines),
                'receipts' => $item['receipts'],
            ], fn ($v) => $v !== null))->all(),
        ]);
    }
}
