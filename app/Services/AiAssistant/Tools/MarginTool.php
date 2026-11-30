<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\Accounting\ReportCostService;
use App\Services\AiAssistant\AssistantUser;

/** Gross profit by product or department, from the accounting module's cost (moving average). */
class MarginTool extends GrowthTool
{
    public const NAME = 'margin';

    protected function description(): string
    {
        return 'Gross profit for a period from the accounting module\'s cost of goods (moving average): overall (net sales without tax and charges, minus returns and cost) '
            .'and by product or department (item line amount minus its cost, highest or lowest profit or margin). '
            .'Only where the company\'s accounting is on and covers the period; receipt date only. Items sold with no known cost are counted, so a margin is not trusted blindly.';
    }

    protected function properties(): array
    {
        $period = self::periodProperties();
        unset($period['date_basis']);

        return [
            ...$period,
            'group' => ['type' => 'string', 'enum' => ['product', 'department'], 'description' => 'product (default) or department.'],
            'sort' => ['type' => 'string', 'enum' => ['profit', 'margin_pct'], 'description' => 'profit (default) or margin_pct.'],
            'order' => ['type' => 'string', 'enum' => ['top', 'bottom'], 'description' => 'top (default) or bottom.'],
            'limit' => ['type' => 'integer', 'description' => 'Rows, 1 to 30 (default 12).'],
        ];
    }

    protected function required(): array
    {
        return ['from', 'to'];
    }

    /** Profit figures are for the owner / admins only. */
    public function allows(AssistantUser $user): bool
    {
        return $user->isManager();
    }

    public function run(AssistantUser $user, array $input): string
    {
        [$from, $to] = self::range($input);
        $branches = self::branches($user, $input);
        $group = self::choice($input, 'group', ['product', 'department'], 'product');
        $sort = self::choice($input, 'sort', ['profit', 'margin_pct'], 'profit');
        $order = self::choice($input, 'order', ['top', 'bottom'], 'top');
        $limit = self::int($input, 'limit', 12, 1, 30);

        $cost = $this->growth->cogs($user->companyId, $branches, $from->toDateString(), $to->toDateString());

        if ($cost === null) {
            $start = ReportCostService::startDate($user->companyId);
            throw new ToolRefused($start
                ? "Costs are known only from {$start} (when automatic accounting started); ask for a period from then."
                : 'Profit is not available: product costs are worked out only when the company\'s accounting module runs automatic posting (Accounting Setup), and that is not running for this company; the cost prices saved on old sales are not reliable. Say so, and offer discount and sales figures instead.');
        }

        $items = collect($this->sales->items($branches, $from->toDateString(), $to->toDateString(), 'receipt', 'product'));
        $names = $this->growth->products($items->pluck('id')->all(), $user->companyId);

        $rows = $items->map(fn ($item) => [
            'id' => $item['id'],
            'name' => $item['name'],
            'department' => $names[$item['id']]['department'] ?? $item['department'] ?? 'No department',
            'qty' => $item['qty'],
            'amount' => $item['amount'],
            'cost' => $cost['cogs'][$item['id']] ?? 0.0,
            'unvalued' => $cost['unvalued'][$item['id']] ?? 0,
        ]);

        if ($group === 'department') {
            $rows = $rows->groupBy('department')->map(fn ($g, $dept) => [
                'name' => (string) $dept, 'department' => null, 'qty' => $g->sum('qty'), 'amount' => $g->sum('amount'), 'cost' => $g->sum('cost'), 'unvalued' => $g->sum('unvalued'),
            ])->values();
        }

        $rows = $rows->filter(fn ($r) => $r['amount'] > 0)->map(fn ($r) => $r + [
            'profit' => $r['amount'] - $r['cost'],
            'margin_pct' => self::pct($r['amount'] - $r['cost'], $r['amount']),
        ]);

        $sorted = $rows->sortBy(fn ($r) => $r[$sort] ?? 0, SORT_REGULAR, $order === 'top')->values()->take($limit);

        $t = $this->sales->totals($branches, $from->toDateString(), $to->toDateString(), 'receipt')['all'] ?? null;
        $revenue = $t ? $t['net'] - $t['tax'] - $t['charges'] - $t['returns'] : 0.0;
        $totalCost = array_sum($cost['cogs']);

        return self::json([
            'scope' => self::scopeInfo($user, $branches, $from, $to, 'receipt') + ['group' => $group, 'sort' => $sort, 'order' => $order],
            'overall' => [
                'revenue_ex_tax_and_charges' => self::money($revenue),
                'cost_of_goods' => self::money($totalCost),
                'gross_profit' => self::money($revenue - $totalCost),
                'gross_margin_pct' => self::pct($revenue - $totalCost, $revenue),
                'sale_lines_without_cost' => array_sum($cost['unvalued']),
            ],
            'rows' => $sorted->map(fn ($r) => array_filter([
                'name' => $r['name'],
                'department' => $r['department'],
                'qty' => round($r['qty'], 2),
                'sales' => self::money($r['amount']),
                'cost' => self::money($r['cost']),
                'profit' => self::money($r['profit']),
                'margin_pct' => $r['margin_pct'],
                'lines_without_cost' => $r['unvalued'] ?: null,
            ], fn ($v) => $v !== null))->all(),
            'note' => 'Row sales are item line totals before the receipt discount, so row profit is before discount; overall is after discount. A product with lines_without_cost shows too much profit.',
        ]);
    }
}
