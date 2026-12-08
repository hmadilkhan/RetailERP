<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Products list se stock opening (ek / selected / saare non-stock items) — Stock Opening page
 * (InventoryController::create_stock_opening) wala hi logic, har item pe:
 *   purchase_rec_gen (GRN-n) → purchase_rec_stock_opening → inventory_stock (lot) →
 *   inventory_stock_report_table (narration 'Stock Opening' — StockOpeningPoster ka JV aur
 *   ValuationService ki cost isi se) → Branch Availability warning.
 * Jis product ka is branch me pehle se lot ho (page ka "already opened") wo skip.
 * Page se farq: report ka branch_id chuni hui branch (page session branch likhta tha) aur date sahi
 * format me (page 'H:s:i' likhta tha). Ijazat: role ke paas "Stock Opening" page (35) ho.
 */
class StockOpeningService
{
    public const PAGE_URL = 'stock-opening';
    public const MAX_ITEMS = 200;      // ek request (browser tukdon me bhejta hai)
    public const MAX_LIST = 3000;      // "all non-stock" modal

    /** Role ko Stock Opening page ki ijazat (sidebar jaisa: role_settings + company package) */
    public function allowed(): bool
    {
        $pageId = DB::table('pages_details')->where('page_url', self::PAGE_URL)->value('id');
        if (!$pageId || !session('roleId')) {
            return false;
        }

        $q = DB::table('role_settings')->where('role_id', session('roleId'))->where('page_id', $pageId);
        $packageId = DB::table('company')->where('company_id', session('company_id'))->value('package_id');
        if ($packageId) {
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('package_module_permissions as pmp')
                ->where('pmp.package_id', $packageId)->whereColumn('pmp.page_id', 'role_settings.page_id'));
        }

        return $q->exists();
    }

    /** Stock Opening page jaisi branches: Sub-Admin (2) = company ki sab, baaqi = apni branch */
    public function branches(): array
    {
        $q = DB::table('branch')->where('company_id', session('company_id'));
        if ((int) session('roleId') !== 2) {
            $q->where('branch_id', session('branch'));
        }

        return $q->orderBy('branch_name')->get(['branch_id', 'branch_name'])
            ->map(fn ($b) => ['id' => (int) $b->branch_id, 'name' => $b->branch_name])->all();
    }

    public function branchAllowed(int $branchId): bool
    {
        return in_array($branchId, array_column($this->branches(), 'id'), true);
    }

    /**
     * Modal ki rows: chune hue products, ya ($ids null) filters ke saare active non-stock (is branch me lot nahi).
     *
     * @return array{items: list<array>, truncated: bool}
     */
    public function items(int $companyId, int $branchId, ?array $ids, array $filters = []): array
    {
        $q = DB::table('inventory_general as g')
            ->leftJoin('inventory_uom as u', 'u.uom_id', '=', 'g.uom_id')
            ->where('g.company_id', $companyId)
            ->select('g.id', 'g.product_name', 'g.item_code', 'u.name as uom_name',
                DB::raw('(SELECT p.cost_price FROM inventory_price p WHERE p.product_id = g.id AND p.status_id = 1 ORDER BY p.price_id DESC LIMIT 1) AS cost'),
                DB::raw('EXISTS (SELECT 1 FROM inventory_stock s WHERE s.product_id = g.id AND s.branch_id = ' . (int) $branchId . ') AS opened'))
            ->orderBy('g.product_name');

        if ($ids !== null) {
            $q->whereIn('g.id', array_map('intval', $ids));
        } else {
            $q->where('g.status', 1)
                ->whereRaw('NOT EXISTS (SELECT 1 FROM inventory_stock s2 WHERE s2.product_id = g.id AND s2.branch_id = ?)', [$branchId]);
            $this->applyFilters($q, $filters, $companyId);
        }

        $rows = $q->limit(self::MAX_LIST + 1)->get();

        return [
            'items' => $rows->take(self::MAX_LIST)->map(fn ($r) => [
                'id'     => (int) $r->id,
                'name'   => $r->product_name,
                'code'   => $r->item_code,
                'uom'    => $r->uom_name,
                'cost'   => $r->cost !== null && (float) $r->cost > 0 ? (float) $r->cost : null,
                'opened' => (bool) $r->opened,
            ])->values()->all(),
            'truncated' => $rows->count() > self::MAX_LIST,
        ];
    }

    /** Products list ke filters (code / name / dept / sdept / rp / ref) */
    private function applyFilters($q, array $f, int $companyId): void
    {
        if (!empty($f['code'])) {
            $q->where('g.item_code', 'like', '%' . $f['code'] . '%');
        }
        if (!empty($f['name'])) {
            $q->where('g.product_name', 'like', '%' . $f['name'] . '%');
        }
        if (!empty($f['dept'])) {
            $q->where('g.department_id', $f['dept']);
        }
        if (!empty($f['sdept']) && $f['sdept'] !== 'all') {
            $q->where('g.sub_department_id', $f['sdept']);
        }
        if (!empty($f['rp'])) {
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('inventory_price as p')
                ->whereColumn('p.product_id', 'g.id')->where('p.retail_price', $f['rp']));
        }
        if (!empty($f['ref'])) {
            $q->whereIn('g.id', DB::table('inventory_reference')->where('refrerence', $f['ref'])
                ->whereIn('product_id', DB::table('inventory_general')->where('company_id', $companyId)->select('id'))
                ->select('product_id'));
        }
    }

    /**
     * @param  list<array{id: mixed, qty: mixed, cost: mixed}>  $items
     * @return array{opened: list<int>, skipped: list<string>, warnings: list<string>}
     */
    public function open(int $companyId, int $branchId, array $items, int $userId): array
    {
        if (!$this->branchAllowed($branchId)) {
            throw new RuntimeException('Branch not allowed.');
        }
        if (empty($items)) {
            throw new RuntimeException('Enter quantity for at least one item.');
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new RuntimeException('Too many items in one request.');
        }

        $clean = [];
        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);
            $qty = $item['qty'] ?? null;
            $cost = $item['cost'] ?? null;
            if (!is_numeric($qty) || (float) $qty <= 0) {
                throw new RuntimeException('Quantity must be greater than 0.');
            }
            if (!is_numeric($cost) || (float) $cost < 0) {
                throw new RuntimeException('Cost must be 0 or more.');
            }
            $clean[$id] = ['qty' => (float) $qty, 'cost' => (float) $cost];
        }

        $products = DB::table('inventory_general')->whereIn('id', array_keys($clean))
            ->where('company_id', $companyId)->get(['id', 'uom_id', 'product_name'])->keyBy('id');
        if ($products->count() !== count($clean)) {
            throw new RuntimeException('Product not found.');
        }

        $opened = [];
        $skipped = [];
        $grnCount = (int) DB::table('purchase_rec_gen')->count('rec_id'); // page: getGrn() + 1

        foreach ($clean as $productId => $v) {
            $product = $products[$productId];

            $done = DB::transaction(function () use ($productId, $product, $v, $branchId, $userId, &$grnCount) {
                // page ka getCheckByStock: is branch me koi bhi lot = already opened
                $exists = DB::table('inventory_stock')->where('product_id', $productId)->where('branch_id', $branchId)
                    ->lockForUpdate()->exists();
                if ($exists) {
                    return false;
                }

                $now = date('Y-m-d H:i:s');
                $grnCount++;
                $grnId = DB::table('purchase_rec_gen')->insertGetId([
                    'GRN'        => 'GRN-' . $grnCount,
                    'user_id'    => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $openingId = DB::table('purchase_rec_stock_opening')->insertGetId([
                    'GRN'     => $grnId,
                    'item_id' => $productId,
                    'qty_rec' => $v['qty'],
                ]);

                DB::table('inventory_stock')->insert([
                    'grn_id'          => $grnId,
                    'product_id'      => $productId,
                    'uom'             => $product->uom_id,
                    'cost_price'      => $v['cost'],
                    'retail_price'    => 0,
                    'wholesale_price' => 0,
                    'discount_price'  => 0,
                    'qty'             => $v['qty'],
                    'balance'         => $v['qty'],
                    'status_id'       => 1,
                    'branch_id'       => $branchId,
                ]);

                // page jaisa running stock: product ki aakhri report row + qty
                $last = DB::select('SELECT SUM(stock) as stock FROM `inventory_stock_report_table` where stock_report_id = (Select MAX(stock_report_id) from inventory_stock_report_table WHERE product_id = ?)', [$productId]);
                $stock = (float) ($last[0]->stock ?? 0) + $v['qty'];

                DB::table('inventory_stock_report_table')->insert([
                    'date'       => $now,
                    'product_id' => $productId,
                    'foreign_id' => $openingId,
                    'branch_id'  => $branchId,
                    'qty'        => $v['qty'],
                    'stock'      => $stock,
                    'cost'       => $v['cost'],
                    'retail'     => 0,
                    'narration'  => 'Stock Opening',
                ]);

                return true;
            });

            if ($done) {
                $opened[] = $productId;
            } else {
                $skipped[] = $product->product_name;
            }
        }

        $warnings = [];
        if ($opened) {
            $warning = app(BranchAvailabilityService::class)->warnIfDisabled($branchId, $opened); // BA.6
            if ($warning) {
                $warnings[] = $warning;
            }
        }

        return ['opened' => $opened, 'skipped' => $skipped, 'warnings' => $warnings];
    }
}
