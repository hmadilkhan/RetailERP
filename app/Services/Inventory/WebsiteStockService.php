<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Website Stock In / Out (docs/plan.md WS): item website pe dikhta rahe magar "Out of stock".
 *
 * website_stock_status: ek row har item (inventory_id unique); row na ho = in stock.
 * Item level — company ki saari websites pe ek jaisa; sirf haath se (products list ka toggle).
 * Sabify API ProductResource "in_stock" isi table se bhejti hai; generateOrder out of stock item ka order rokta hai.
 */
class WebsiteStockService
{
    public const TABLE = 'website_stock_status';

    private static ?bool $ready = null;

    /** Seedhi query — Schema::hasTable temporary table (test) nahi dekhta */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                DB::select('SELECT 1 FROM ' . self::TABLE . ' LIMIT 0');
                self::$ready = true;
            } catch (Throwable $e) {
                self::$ready = false;
            }
        }

        return self::$ready;
    }

    /** Test ke liye (temporary table banane / girane ke baad) */
    public static function forgetReady(): void
    {
        self::$ready = null;
    }

    /**
     * @return array{in_stock: bool}
     */
    public function set(int $productId, bool $inStock, int $companyId, ?int $userId = null): array
    {
        if (!self::ready()) {
            throw new RuntimeException('Website stock status is not set up yet.');
        }

        $owned = DB::table('inventory_general')->where('id', $productId)->where('company_id', $companyId)->exists();
        if (!$owned) {
            throw new RuntimeException('Product not found.');
        }

        $now = date('Y-m-d H:i:s');
        $existing = DB::table(self::TABLE)->where('inventory_id', $productId)->first();
        if ($existing) {
            DB::table(self::TABLE)->where('id', $existing->id)->update([
                'company_id' => $companyId,
                'in_stock'   => $inStock ? 1 : 0,
                'changed_by' => $userId,
                'updated_at' => $now,
            ]);
        } elseif (!$inStock) {
            // row na ho = in stock, is liye sirf out of stock pe nayi row
            DB::table(self::TABLE)->insert([
                'company_id'   => $companyId,
                'inventory_id' => $productId,
                'in_stock'     => 0,
                'changed_by'   => $userId,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
        }

        return ['in_stock' => $this->inStock($productId)];
    }

    public function inStock(int $productId): bool
    {
        return !in_array($productId, $this->outOfStockIds([$productId]), true);
    }

    /**
     * @param  int[]  $productIds
     * @return int[]  in me se jo out of stock hain
     */
    public function outOfStockIds(array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($productIds) || !self::ready()) {
            return [];
        }

        return DB::table(self::TABLE)
            ->whereIn('inventory_id', $productIds)
            ->where('in_stock', 0)
            ->pluck('inventory_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
