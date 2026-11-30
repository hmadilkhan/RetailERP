<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** Who buys: top customers, new vs returning, and regulars who stopped coming. */
class CustomerInsightTool extends GrowthTool
{
    public const NAME = 'customer_insight';

    protected function description(): string
    {
        return 'Customers for a period (only sales with a named customer; walk-in sales are counted separately): how many bought, how many were new (never bought before) or returning, '
            .'the top customers by net sales, and customers who stopped buying (bought in the half year before but nothing for lapsed_days up to the end of the period), '
            .'with what they used to spend. Names only; phone numbers are not shared here, the person can export them from the Customers screen.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'lapsed_days' => ['type' => 'integer', 'description' => 'A customer counts as stopped after this many days without buying (30 to 180, default 60).'],
            'limit' => ['type' => 'integer', 'description' => 'Customers in each list, 1 to 25 (default 10).'],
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
        $lapsedDays = self::int($input, 'lapsed_days', 60, 30, 180);
        $limit = self::int($input, 'limit', 10, 1, 25);

        $data = $this->growth->customers($branches, $from->toDateString(), $to->toDateString(), $basis, $user->companyId);
        $customers = collect($data['customers']);
        $named = $customers->sum('net');
        $all = $named + $data['walk_in']['net'];
        $new = $customers->where('before', false);
        $returning = $customers->where('before', true);

        // Stopped: bought in the 180 days before the quiet spell, nothing during it.
        $quietFrom = $to->subDays($lapsedDays - 1);
        $lapsed = collect($this->growth->lapsed($branches, $quietFrom->subDays(180)->toDateString(), $quietFrom->toDateString(), $to->toDateString(), $user->companyId));

        $list = fn ($rows) => $rows->take($limit)->map(fn ($c) => [
            'name' => $c['name'],
            'receipts' => $c['receipts'],
            'net' => self::money($c['net']),
            'last_bought' => $c['last'],
        ])->values()->all();

        return self::json([
            'scope' => self::scopeInfo($user, $branches, $from, $to, $basis),
            'net_sales' => ['named_customers' => self::money($named), 'walk_in_or_no_customer' => self::money($data['walk_in']['net']), 'named_share_pct' => self::pct($named, $all)],
            'customers_who_bought' => $customers->count(),
            'new_customers' => ['count' => $new->count(), 'net' => self::money($new->sum('net'))],
            'returning_customers' => ['count' => $returning->count(), 'net' => self::money($returning->sum('net'))],
            'receipts_per_customer' => $customers->count() ? round($customers->sum('receipts') / $customers->count(), 2) : null,
            'top_customers' => $list($customers->sortByDesc('net')),
            'stopped_buying' => [
                'rule' => "bought between {$quietFrom->subDays(180)->toDateString()} and {$quietFrom->subDay()->toDateString()}, nothing from {$quietFrom->toDateString()} to {$to->toDateString()}",
                'count' => $lapsed->count(),
                'their_spend_before' => self::money($lapsed->sum('net')),
                'regulars_3_or_more_visits' => ['count' => $lapsed->where('receipts', '>=', 3)->count(), 'their_spend_before' => self::money($lapsed->where('receipts', '>=', 3)->sum('net'))],
                'biggest' => $list($lapsed->sortByDesc('net')),
            ],
        ]);
    }
}
