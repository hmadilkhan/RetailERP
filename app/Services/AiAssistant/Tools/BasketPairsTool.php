<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use Illuminate\Support\Facades\DB;

/** Products bought together on the same receipt: ideas for combos, deals and upselling. */
class BasketPairsTool extends GrowthTool
{
    public const NAME = 'basket_pairs';

    private const BASKET_DAYS = 120;

    protected function description(): string
    {
        return 'Products that are bought together on the same sale receipt, for combos, deals, bundles and upselling: '
            .'how many receipts had both, and how often a buyer of one also took the other (with_a_pct, with_b_pct) and lift (above 1 = together more than chance). '
            .'Give product to see only what goes with that product. Also how many receipts have more than one item. At most '.self::BASKET_DAYS.' days.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'product' => ['type' => 'string', 'description' => 'Optional: only pairs with this product (part of its name, or its item code).'],
            'limit' => ['type' => 'integer', 'description' => 'Pairs to list, 1 to 25 (default 12).'],
        ];
    }

    protected function required(): array
    {
        return ['from', 'to'];
    }

    public function run(AssistantUser $user, array $input): string
    {
        [$from, $to] = self::range($input);

        if ($from->diffInDays($to) + 1 > self::BASKET_DAYS) {
            throw new ToolRefused('At most '.self::BASKET_DAYS.' days for basket pairs.');
        }

        $branches = self::branches($user, $input);
        $basis = $this->basis($user, $input);
        $limit = self::int($input, 'limit', 12, 1, 25);
        $productId = null;
        $search = trim((string) ($input['product'] ?? ''));

        if ($search !== '') {
            $match = DB::table('inventory_general')->where('company_id', $user->companyId)
                ->where(fn ($q) => $q->where('item_code', $search)->orWhere('product_name', 'like', '%'.mb_substr($search, 0, 60).'%'))
                ->limit(6)->get(['id', 'product_name', 'item_code']);

            if ($match->isEmpty()) {
                throw new ToolRefused("No product matches \"{$search}\".");
            }
            if ($match->count() > 1 && ! $match->contains(fn ($p) => (string) $p->item_code === $search)) {
                throw new ToolRefused('Several products match; ask again with one item code: '.$match->map(fn ($p) => "{$p->product_name} ({$p->item_code})")->implode(', ').'.');
            }
            $productId = (int) ($match->firstWhere('item_code', $search)->id ?? $match->first()->id);
        }

        $data = $this->growth->pairs($branches, $from->toDateString(), $to->toDateString(), $basis, $productId);
        $names = $this->growth->products(array_merge(...array_map(fn ($p) => [$p['a'], $p['b']], $data['pairs'] ?: [['a' => 0, 'b' => 0]])), $user->companyId);
        $receipts = max(1, $data['receipts']);

        $pairs = collect($data['pairs'])->take($limit)->map(function ($p) use ($data, $names, $receipts) {
            $a = $data['items'][$p['a']] ?? 0;
            $b = $data['items'][$p['b']] ?? 0;

            return [
                'a' => $names[$p['a']]['name'] ?? "#{$p['a']}",
                'b' => $names[$p['b']]['name'] ?? "#{$p['b']}",
                'receipts_together' => $p['n'],
                'with_a_pct' => self::pct($p['n'], $a),
                'with_b_pct' => self::pct($p['n'], $b),
                'lift' => $a && $b ? round($p['n'] * $receipts / ($a * $b), 2) : null,
            ];
        })->values()->all();

        return self::json([
            'scope' => self::scopeInfo($user, $branches, $from, $to, $basis) + array_filter(['product' => $productId ? ($names[$productId]['name'] ?? $search) : null]),
            'receipts' => $data['receipts'],
            'receipts_with_2_or_more_items' => $data['multi'],
            'multi_item_pct' => self::pct($data['multi'], $data['receipts']),
            'pairs' => $pairs,
            'note' => 'with_a_pct = of receipts with a, how many also had b. Receipts with more than 25 different items (bulk bills) are left out.',
        ]);
    }
}
