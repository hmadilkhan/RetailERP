<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\CustomerScope;
use App\Services\AiAssistant\SalesInsightService;
use Illuminate\Support\Facades\DB;

/** A customer by name, mobile or card: contact, balance (udhaar / advance), what they bought, last orders (AI.7). */
class CustomerLookupTool extends LookupTool
{
    public const NAME = 'customer_lookup';

    protected function description(): string
    {
        return 'Find a customer of this company by name, mobile number or membership card, and give their contact details, their balance '
            .'(positive = the customer owes the business / udhaar, negative = advance they paid), how much they have bought (delivered orders, in the branches this login sees), '
            .'when they last bought, their last orders, and a link to their ledger. Use find_orders to search their orders by date or amount.';
    }

    protected function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'Part of the name, a mobile number, or a membership card number.'],
            'customer_id' => ['type' => 'integer', 'description' => 'Or the customer\'s id, from an earlier result.'],
            'limit' => ['type' => 'integer', 'description' => 'Customers to return when several match, 1 to 10 (default 5).'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $limit = self::int($input, 'limit', 5, 1, 10);
        $id = self::int($input, 'customer_id', 0, 0, PHP_INT_MAX);
        $query = self::text($input, 'query', 60);

        if ($id > 0) {
            $ids = CustomerScope::isTheirs($user, $id) ? [$id] : [];
        } elseif ($query !== '') {
            $ids = CustomerScope::search($user, $query, $limit + 1);
        } else {
            throw new ToolRefused('Give query (name, mobile or card number) or customer_id.');
        }

        if ($ids === []) {
            return self::json(['customers' => [], 'note' => 'No customer of this company matches.']);
        }

        $more = count($ids) > $limit;
        $ids = array_slice($ids, 0, $limit);
        $in = self::ids($ids);
        $branches = self::ids($user->branchIds);

        $people = DB::table('customers')->whereIn('id', $ids)->get(['id', 'name', 'mobile', 'phone', 'alternate_number', 'membership_card_no', 'address', 'credit_limit', 'status_id', 'slug', 'created_at'])->keyBy('id');

        // The signed balance the customers screens work out (app/Customer.php getCustAdvance):
        // order lines less what was paid on them, plus manual debits, less manual credits.
        $balances = collect(self::select("
            SELECT cust_id,
                SUM(CASE WHEN receipt_no <> 0 THEN total_amount - credit ELSE 0 END)
                + SUM(CASE WHEN receipt_no = 0 THEN debit ELSE 0 END)
                - SUM(CASE WHEN receipt_no = 0 THEN credit ELSE 0 END) AS balance
            FROM customer_account WHERE cust_id IN ({$in}) GROUP BY cust_id"))->keyBy('cust_id');

        $bought = collect(self::select('
            SELECT r.customer_id, COUNT(*) AS orders, SUM(r.total_amount + 0) AS net, MIN(r.date) AS first_date, MAX(r.date) AS last_date
            FROM sales_receipts r
            WHERE r.customer_id IN ('.$in.') AND r.branch IN ('.$branches.') AND '.SalesInsightService::SALE." AND r.date LIKE '____-__-__'
            GROUP BY r.customer_id"))->keyBy('customer_id');

        $customers = [];

        foreach ($ids as $cid) {
            $c = $people->get($cid);
            if (! $c) {
                continue;
            }

            $recent = self::select('
                SELECT r.id, r.date, r.status, r.void_receipt, r.total_amount, r.branch
                FROM sales_receipts r
                WHERE r.customer_id = ? AND r.branch IN ('.$branches.')
                ORDER BY r.id DESC LIMIT 5', [$cid]);

            $b = $bought->get($cid);
            $balance = (float) ($balances->get($cid)->balance ?? 0);

            $customers[] = array_filter([
                'customer_id' => (int) $c->id,
                'name' => $c->name,
                'mobile' => $c->mobile ?: null,
                'phone' => $c->phone ?: null,
                'other_number' => $c->alternate_number ?: null,
                'membership_card' => $c->membership_card_no ?: null,
                'address' => $c->address ?: null,
                'active' => (int) $c->status_id === 2 ? false : null,
                'customer_since' => $c->created_at ? substr((string) $c->created_at, 0, 10) : null,
                'balance' => self::money($balance),
                'balance_means' => $balance > 0.5 ? 'customer owes the business' : ($balance < -0.5 ? 'advance paid by the customer' : 'nothing due'),
                'credit_limit' => (int) $c->credit_limit ? (int) $c->credit_limit : null,
                'delivered_orders' => $b ? (int) $b->orders : 0,
                'bought_total' => $b ? self::money($b->net) : 0.0,
                'first_bought' => $b->first_date ?? null,
                'last_bought' => $b->last_date ?? null,
                'last_orders' => collect($recent)->map(fn ($r) => [
                    'order_id' => (int) $r->id,
                    'date' => $r->date,
                    'branch' => self::branchName($user, $r->branch),
                    'status' => self::status($r),
                    'net_amount' => self::money($r->total_amount),
                ])->all(),
                'ledger_link' => $c->slug ? '/ledgerDetails/'.$c->slug : null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        return self::json([
            'customers' => $customers,
            'more_match' => $more ? 'More customers match: ask for more of the name or the mobile number.' : null,
            'note' => $user->isManager() ? null : 'Orders and amounts are for the branches this login sees; the balance is the customer\'s whole account.',
        ]);
    }
}
