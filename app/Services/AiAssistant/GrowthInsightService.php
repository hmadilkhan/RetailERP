<?php

namespace App\Services\AiAssistant;

use App\Services\Accounting\ReportCostService;
use Illuminate\Support\Facades\DB;

/**
 * Queries behind the assistant's growth tools (AI.3): items bought together,
 * customers, stock signals, daily sales for a forecast, and profit. Same sale
 * definition, scoping, timeout and cache as SalesInsightService.
 */
class GrowthInsightService extends SalesInsightService
{
    /** Receipts with more lines than this are left out of basket pairs (bulk / wholesale bills). */
    public const BASKET_MAX_LINES = 25;

    /** Stock rows at or above this are POS placeholders ("unlimited"), not real stock. */
    public const PLACEHOLDER_QTY = 99999;

    /**
     * Pairs of products on the same sale receipt.
     *
     * @param  array<int, int>  $branches
     * @return array{receipts: int, multi: int, items: array<int, int>, pairs: array<int, array{a: int, b: int, n: int}>}
     */
    public function pairs(array $branches, string $from, string $to, string $basis, ?int $productId = null): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $from, $to, $basis, $productId, $sale) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, $basis, $sale);

            // receipt => distinct items, for receipts small enough to be a basket
            $baskets = "SELECT d.receipt_id, d.item_code FROM ({$scope}) k
                JOIN sales_receipt_details d ON d.receipt_id = k.id
                WHERE d.item_code > 0 AND d.receipt_id IN (
                    SELECT receipt_id FROM sales_receipt_details d2 WHERE d2.receipt_id = k.id GROUP BY receipt_id HAVING COUNT(DISTINCT item_code) <= ".self::BASKET_MAX_LINES.'
                )
                GROUP BY d.receipt_id, d.item_code';

            $counts = $this->select("SELECT COUNT(*) AS receipts, SUM(n > 1) AS multi FROM (SELECT receipt_id, COUNT(*) AS n FROM ({$baskets}) b GROUP BY receipt_id) x", $bindings)[0];
            $items = collect($this->select("SELECT item_code, COUNT(*) AS n FROM ({$baskets}) b GROUP BY item_code", $bindings))
                ->mapWithKeys(fn ($row) => [(int) $row->item_code => (int) $row->n])->all();

            $only = $productId ? ' AND (a.item_code = ? OR b.item_code = ?)' : '';
            $pairBindings = [...$bindings, ...$bindings, ...($productId ? [$productId, $productId] : [])];

            $pairs = $this->select("
                SELECT a.item_code AS a, b.item_code AS b, COUNT(*) AS n
                FROM ({$baskets}) a
                JOIN ({$baskets}) b ON b.receipt_id = a.receipt_id AND b.item_code > a.item_code
                WHERE 1 = 1 {$only}
                GROUP BY a.item_code, b.item_code
                HAVING n >= 2
                ORDER BY n DESC
                LIMIT 300", $pairBindings);

            return [
                'receipts' => (int) $counts->receipts,
                'multi' => (int) $counts->multi,
                'items' => $items,
                'pairs' => array_map(fn ($row) => ['a' => (int) $row->a, 'b' => (int) $row->b, 'n' => (int) $row->n], $pairs),
            ];
        });
    }

    /**
     * Sales per customer in the period (walk-in left out), with whether they bought before it.
     *
     * @param  array<int, int>  $branches
     * @return array{customers: array<int, array{id: int, name: string, receipts: int, net: float, last: string, before: bool}>, walk_in: array{receipts: int, net: float}}
     */
    public function customers(array $branches, string $from, string $to, string $basis, int $companyId): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $from, $to, $basis, $companyId, $sale) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, $basis, $sale);
            $in = self::ids($branches);

            $rows = $this->select("
                SELECT r.customer_id AS id, COUNT(*) AS receipts, SUM(r.total_amount + 0) AS net, MAX(k.bdate) AS last
                FROM ({$scope}) k JOIN sales_receipts r ON r.id = k.id
                GROUP BY r.customer_id", $bindings);

            $walk = ['receipts' => 0, 'net' => 0.0];
            $known = [];

            $names = $this->customerNames(collect($rows)->pluck('id')->filter(fn ($id) => (int) $id > 0)->all());

            foreach ($rows as $row) {
                if ((int) $row->id <= 0 || self::isWalkIn($names[(int) $row->id] ?? '')) {
                    $walk['receipts'] += (int) $row->receipts;
                    $walk['net'] += (float) $row->net;

                    continue;
                }
                $known[(int) $row->id] = ['receipts' => (int) $row->receipts, 'net' => (float) $row->net, 'last' => (string) $row->last];
            }

            // Who bought before the period (in these branches): the rest are new.
            $before = [];
            foreach (array_chunk(array_keys($known), 1000) as $chunk) {
                $ids = implode(',', $chunk);
                foreach ($this->select("SELECT DISTINCT customer_id FROM sales_receipts
                    WHERE customer_id IN ({$ids}) AND branch IN ({$in}) AND date < ? AND date LIKE '____-__-__' AND ".str_replace('r.', '', $sale), [$from]) as $row) {
                    $before[(int) $row->customer_id] = true;
                }
            }

            $customers = [];
            foreach ($known as $id => $c) {
                $customers[] = ['id' => $id, 'name' => trim((string) ($names[$id] ?? '')) ?: "Customer #{$id}", ...$c, 'before' => isset($before[$id])];
            }

            return ['customers' => $customers, 'walk_in' => $walk];
        });
    }

    /**
     * Customers who bought in the look-back window before `quietFrom` and not since.
     *
     * @param  array<int, int>  $branches
     * @return array<int, array{id: int, name: string, receipts: int, net: float, last: string}>
     */
    public function lapsed(array $branches, string $windowFrom, string $quietFrom, string $to, int $companyId): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $windowFrom, $quietFrom, $to, $companyId, $sale) {
            [$scope, $bindings] = $this->scope($branches, $windowFrom, $to, 'receipt', $sale);

            $rows = collect($this->select("
                SELECT r.customer_id AS id, COUNT(*) AS receipts, SUM(r.total_amount + 0) AS net, MAX(k.bdate) AS last
                FROM ({$scope}) k JOIN sales_receipts r ON r.id = k.id
                WHERE r.customer_id > 0
                GROUP BY r.customer_id
                HAVING last < ?", [...$bindings, $quietFrom]));

            $names = $this->customerNames($rows->pluck('id')->all());
            $rows = $rows->reject(fn ($row) => self::isWalkIn($names[(int) $row->id] ?? ''));

            return $rows->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => trim((string) ($names[$row->id] ?? '')) ?: "Customer #{$row->id}",
                'receipts' => (int) $row->receipts,
                'net' => (float) $row->net,
                'last' => (string) $row->last,
            ])->values()->all();
        });
    }

    /**
     * Stock on hand per branch and product (placeholder lots left out), and its value at cost.
     *
     * @param  array<int, int>  $branches
     * @return array<string, array{branch: int, product: int, qty: float, value: float, placeholder: bool}>
     */
    public function stock(array $branches): array
    {
        return $this->cached(__FUNCTION__, func_get_args(), function () use ($branches) {
            $in = self::ids($branches);
            $out = [];

            foreach ($this->select("
                SELECT s.branch_id, s.product_id,
                    SUM(CASE WHEN s.balance < ".self::PLACEHOLDER_QTY.' THEN s.balance ELSE 0 END) AS qty,
                    SUM(CASE WHEN s.balance > 0 AND s.balance < '.self::PLACEHOLDER_QTY." THEN s.balance * (s.cost_price + 0) ELSE 0 END) AS value,
                    MAX(s.balance >= ".self::PLACEHOLDER_QTY.") AS placeholder
                FROM inventory_stock s
                WHERE s.branch_id IN ({$in}) AND s.status_id = 1
                GROUP BY s.branch_id, s.product_id", []) as $row) {
                $out[$row->branch_id.':'.$row->product_id] = [
                    'branch' => (int) $row->branch_id,
                    'product' => (int) $row->product_id,
                    'qty' => (float) $row->qty,
                    'value' => (float) $row->value,
                    'placeholder' => (bool) $row->placeholder,
                ];
            }

            return $out;
        });
    }

    /**
     * Quantity and amount sold per branch and product (receipt date).
     *
     * @param  array<int, int>  $branches
     * @return array<string, array{branch: int, product: int, qty: float, amount: float}>
     */
    public function soldByBranch(array $branches, string $from, string $to): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $from, $to, $sale) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, 'receipt', '('.$sale.' OR '.self::WEB_RETURN.')');
            $out = [];

            foreach ($this->select("
                SELECT r.branch, d.item_code,
                    SUM(CASE WHEN r.status = 14 THEN -(d.total_qty + 0) ELSE d.total_qty + 0 END) AS qty,
                    SUM(CASE WHEN r.status = 14 THEN -(d.total_amount + 0) ELSE d.total_amount + 0 END) AS amount
                FROM ({$scope}) k JOIN sales_receipts r ON r.id = k.id JOIN sales_receipt_details d ON d.receipt_id = r.id
                WHERE d.item_code > 0
                GROUP BY r.branch, d.item_code", $bindings) as $row) {
                $out[$row->branch.':'.$row->item_code] = ['branch' => (int) $row->branch, 'product' => (int) $row->item_code, 'qty' => (float) $row->qty, 'amount' => (float) $row->amount];
            }

            return $out;
        });
    }

    /**
     * Cost of goods sold per product from the accounting valuation (receipt date), or null when
     * the company's valuation does not cover the period.
     *
     * @param  array<int, int>  $branches
     * @return array{cogs: array<int, float>, unvalued: array<int, int>}|null
     */
    public function cogs(int $companyId, array $branches, string $from, string $to): ?array
    {
        $start = ReportCostService::startDate($companyId);

        if ($start === null || $from < $start) {
            return null;
        }

        return $this->cached(__FUNCTION__, func_get_args(), function () use ($companyId, $branches, $from, $to) {
            $in = self::ids($branches);
            $cogs = $unvalued = [];

            foreach ($this->select("SELECT product_id, SUM(cogs) AS cogs, SUM(unvalued_lines) AS unvalued FROM stock_valuation_daily
                WHERE company_id = ? AND branch_id IN ({$in}) AND date BETWEEN ? AND ? GROUP BY product_id", [$companyId, $from, $to]) as $row) {
                $cogs[(int) $row->product_id] = (float) $row->cogs;
                $unvalued[(int) $row->product_id] = (int) $row->unvalued;
            }

            return ['cogs' => $cogs, 'unvalued' => $unvalued];
        });
    }

    /**
     * Product names, codes and departments.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{name: string, code: ?string, department: ?string}>
     */
    public function products(array $ids, int $companyId): array
    {
        $out = [];

        foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
            foreach (DB::table('inventory_general as g')->leftJoin('inventory_department as dp', 'dp.department_id', '=', 'g.department_id')
                ->whereIn('g.id', $chunk)->where('g.company_id', $companyId)
                ->get(['g.id', 'g.product_name', 'g.item_code', 'dp.department_name']) as $row) {
                $out[(int) $row->id] = ['name' => (string) $row->product_name, 'code' => $row->item_code !== null ? (string) $row->item_code : null, 'department' => $row->department_name];
            }
        }

        return $out;
    }

    /** @return array<int, string> customer id => name */
    private function customerNames(array $ids): array
    {
        $names = [];

        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 1000) as $chunk) {
            $names += DB::table('customers')->whereIn('id', $chunk)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        }

        return $names;
    }

    /** A customer named "Walk In" (and the like) is the business's stand-in for no customer. */
    private static function isWalkIn(string $name): bool
    {
        return (bool) preg_match('/^\s*(walk\s*-?\s*in|cash\s+customer|counter\s+sale)/i', $name);
    }
}
