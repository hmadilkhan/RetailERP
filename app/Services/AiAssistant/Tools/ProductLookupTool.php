<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\GrowthInsightService;

/** A product by name or code: prices and the stock in each branch (AI.7). */
class ProductLookupTool extends LookupTool
{
    public const NAME = 'product_lookup';

    protected function description(): string
    {
        return 'Find products of this company by name, item code or barcode, and give each one\'s department, unit, prices (retail, wholesale, online, discount price) '
            .'and the stock on hand in each branch this login sees (with the nearest expiry date where batches have one). '
            .'Prices are the company\'s; the POS can have a branch price of its own. A business that sells services (laundry and the like) gets prices only, no stock.';
    }

    protected function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'Part of the product name, or its item code / barcode.'],
            'department' => ['type' => 'string', 'description' => 'Optional: part of the department name, to narrow the search.'],
            'branch_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Stock for these branches only (from This session). Default: all the person may see.'],
            'limit' => ['type' => 'integer', 'description' => 'Products to return, 1 to 15 (default 8).'],
        ];
    }

    protected function required(): array
    {
        return ['query'];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $query = self::text($input, 'query', 60);
        $department = self::text($input, 'department', 60);
        $branches = self::branches($user, $input);
        $limit = self::int($input, 'limit', 8, 1, 15);

        if ($query === '') {
            throw new ToolRefused('Give part of the product name or its code.');
        }

        $like = '%'.addcslashes($query, '%_\\').'%';
        $starts = addcslashes($query, '%_\\').'%';
        $bindings = [$user->companyId, $query, $like];
        $byDepartment = '';

        if ($department !== '') {
            $byDepartment = 'AND d.department_name LIKE ?';
            $bindings[] = '%'.addcslashes($department, '%_\\').'%';
        }

        array_push($bindings, $query, $starts);

        $products = self::select("
            SELECT g.id, g.item_code, g.product_name, g.status, g.slug, d.department_name, sd.sub_depart_name, u.name AS unit
            FROM inventory_general g
            LEFT JOIN inventory_department d ON d.department_id = g.department_id
            LEFT JOIN inventory_sub_department sd ON sd.sub_department_id = g.sub_department_id
            LEFT JOIN inventory_uom u ON u.uom_id = g.uom_id
            WHERE g.company_id = ? AND (g.item_code = ? OR g.product_name LIKE ?) {$byDepartment}
            ORDER BY g.item_code = ? DESC, g.product_name LIKE ? DESC, g.status = 1 DESC, g.product_name
            LIMIT ".($limit + 1), $bindings);

        if ($products === []) {
            return self::json(['products' => [], 'note' => "No product of this company matches \"{$query}\"."]);
        }

        $services = app(AssistantAvailability::class)->sellsServices($user->companyId);
        $more = count($products) > $limit;
        $products = array_slice($products, 0, $limit);
        $ids = self::ids(array_map(fn ($p) => (int) $p->id, $products));
        $in = self::ids($branches);

        $prices = collect(self::select("
            SELECT product_id, retail_price, wholesale_price, online_price, discount_price
            FROM inventory_price WHERE product_id IN ({$ids}) AND status_id = 1 ORDER BY price_id"))->keyBy('product_id');

        // As stock_signals reads it: current lots, without the POS "unlimited" placeholder rows.
        $placeholder = GrowthInsightService::PLACEHOLDER_QTY;
        $stock = collect(self::select("
            SELECT product_id, branch_id,
                SUM(CASE WHEN balance < {$placeholder} THEN balance ELSE 0 END) AS qty,
                MAX(balance >= {$placeholder}) AS unlimited,
                MIN(CASE WHEN balance > 0 AND expiry_date IS NOT NULL AND expiry_date > '1971-01-01' THEN expiry_date END) AS expiry
            FROM inventory_stock
            WHERE product_id IN ({$ids}) AND branch_id IN ({$in}) AND status_id = 1
            GROUP BY product_id, branch_id"))->groupBy('product_id');

        return self::json([
            'products' => collect($products)->map(function ($p) use ($prices, $stock, $user, $services) {
                $price = $prices->get($p->id);
                $rows = $services ? collect() : $stock->get($p->id, collect());

                return array_filter([
                    'product_id' => (int) $p->id,
                    'name' => $p->product_name,
                    'code' => $p->item_code ?: null,
                    'department' => trim(($p->department_name ?? '').($p->sub_depart_name ? ' › '.$p->sub_depart_name : '')) ?: null,
                    'unit' => $p->unit,
                    'active' => (int) $p->status === 1 ? null : false,
                    'prices' => $price ? array_filter([
                        'retail' => self::money($price->retail_price),
                        'wholesale' => (float) $price->wholesale_price ? self::money($price->wholesale_price) : null,
                        'online' => (float) $price->online_price ? self::money($price->online_price) : null,
                        'discount_price' => (float) $price->discount_price ? self::money($price->discount_price) : null,
                    ], fn ($v) => $v !== null) : null,
                    'stock' => $services ? null : ($rows->map(fn ($s) => array_filter([
                        'branch' => self::branchName($user, $s->branch_id),
                        'qty' => (bool) $s->unlimited && (float) $s->qty == 0.0 ? 'not tracked (unlimited)' : round((float) $s->qty, 2),
                        'nearest_expiry' => $s->expiry ? substr((string) $s->expiry, 0, 10) : null,
                    ], fn ($v) => $v !== null))->values()->all() ?: 'no stock record in these branches'),
                    'total_qty' => $services ? null : round((float) $rows->sum('qty'), 2),
                    'link' => $p->slug ? '/edit-invent/'.$p->slug : null,
                ], fn ($v) => $v !== null && $v !== '');
            })->all(),
            'more_match' => $more ? 'More products match: give more of the name, or the code.' : null,
            'note' => $services ? 'This business sells services (About the business): items are services, so no stock is given; do not talk about their stock.' : null,
        ]);
    }
}
