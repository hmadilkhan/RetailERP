<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures for the AI Sales Assistant (AI.2). Read-only; one definition
 * of a sale for every tool, the same as the accounting module's SalesPoster:
 *
 * - a sale is a receipt with status 4 (Delivered) and void_receipt 0; a web
 *   return is status 14 with is_sale_return 1 and counts against sales;
 * - discount / tax / charges come from the receipt's last
 *   sales_account_subdetails row (some receipts have two);
 * - gross = actual_amount, or, where it is empty (before 2023),
 *   net + discount − tax − charges;
 * - receipts whose date is not Y-m-d are skipped (one junk row in the DB).
 *
 * Two date bases:
 * - receipt: sales_receipts.date (business date; accounting uses it);
 * - opening: the date of the shift (sales_opening) the receipt was rung up
 *   in, as the older sales reports do. Receipts with no shift (website
 *   orders) fall back to their own date, so they are not lost.
 *
 * Every query is limited to the given branches (already checked against the
 * user) and capped with MariaDB's max_statement_time.
 */
class SalesInsightService
{
    public const SALE = '(r.status = 4 AND r.void_receipt = 0)';

    public const WEB_RETURN = '(r.status = 14 AND r.is_sale_return = 1)';

    public const VOID = '(r.status = 12 OR (r.status = 4 AND r.void_receipt = 1))';

    /** Booked but not delivered yet: Pending, Processing, Ready, Dispatch, Rider assigned, Picked up. */
    public const OPEN = '(r.status IN (1, 2, 3, 6, 9, 10) AND r.void_receipt = 0)';

    /**
     * Every order except void, cancelled, held and returns: for businesses whose orders stay
     * Pending although sold and paid (ALL BURGER CUISINE, 2026-12-01: 2,236 paid Pending orders).
     */
    public const BOOKED = '(r.status IN (1, 2, 3, 4, 6, 9, 10) AND r.void_receipt = 0)';

    public const RULES = ['auto', 'delivered', 'booked'];

    /** @var array<int, int> branch => company */
    private static array $companyOf = [];

    /** Grouping expressions over the scope (k.bdate = business date on the chosen basis). */
    private const GROUPS = [
        'all' => "'all'",
        'day' => 'k.bdate',
        // the Monday the week starts on
        'week' => 'DATE_SUB(k.bdate, INTERVAL WEEKDAY(k.bdate) DAY)',
        'month' => 'LEFT(k.bdate, 7)',
        'weekday' => 'DAYOFWEEK(k.bdate)',
        'hour' => 'LEFT(r.time, 2)',
        'branch' => 'r.branch',
        'terminal' => 'r.terminal_id',
        'payment_mode' => 'r.payment_id',
        'order_mode' => 'r.order_mode_id',
        'channel' => 'r.web',
        'sales_person' => 'r.sales_person_id',
        'user' => 'r.userid',
    ];

    /**
     * Sales and web returns per group: receipts, gross, discount, tax, charges, net.
     *
     * @param  array<int, int>  $branches
     * @return array<string, array{receipts: int, gross: float, discount: float, tax: float, charges: float, net: float, return_receipts: int, returns: float}>
     */
    public function totals(array $branches, string $from, string $to, string $basis, string $group = 'all'): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $from, $to, $basis, $group, $sale) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, $basis, '('.$sale.' OR '.self::WEB_RETURN.')');
            $by = self::GROUPS[$group];

            $rows = $this->select("
                SELECT grp, kind, COUNT(*) AS receipts, SUM(gross) AS gross, SUM(discount) AS discount, SUM(tax) AS tax,
                       SUM(charges) AS charges, SUM(net) AS net, SUM(discount > 0) AS discounted,
                       SUM(gross > 0 AND discount / gross >= 0.3) AS heavy
                FROM (
                    SELECT {$by} AS grp, CASE WHEN r.status = 14 THEN 'return' ELSE 'sale' END AS kind,
                        r.total_amount + 0 AS net,
                        COALESCE(s.discount_amount, 0) AS discount,
                        COALESCE(s.sales_tax_amount, 0) + COALESCE(s.srb + 0, 0) AS tax,
                        COALESCE(s.service_tax_amount, 0) + COALESCE(s.delivery_charges_amount, 0) AS charges,
                        CASE WHEN COALESCE(r.actual_amount + 0, 0) > 0 THEN r.actual_amount + 0
                             ELSE (r.total_amount + 0) + COALESCE(s.discount_amount, 0)
                                  - (COALESCE(s.sales_tax_amount, 0) + COALESCE(s.srb + 0, 0))
                                  - (COALESCE(s.service_tax_amount, 0) + COALESCE(s.delivery_charges_amount, 0)) END AS gross
                    FROM ({$scope}) k
                    JOIN sales_receipts r ON r.id = k.id
                    LEFT JOIN sales_account_subdetails s
                        ON s.id = (SELECT MAX(s2.id) FROM sales_account_subdetails s2 WHERE s2.receipt_id = r.id)
                ) x
                GROUP BY grp, kind", $bindings);

            $out = [];

            foreach ($rows as $row) {
                $key = (string) $row->grp;
                $out[$key] ??= ['receipts' => 0, 'gross' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'charges' => 0.0, 'net' => 0.0, 'return_receipts' => 0, 'returns' => 0.0, 'discounted' => 0, 'heavy' => 0];

                if ($row->kind === 'return') {
                    // A web return's total is the refunded amount (SalesReturnDuplicateService).
                    $out[$key]['return_receipts'] += (int) $row->receipts;
                    $out[$key]['returns'] += (float) $row->net;

                    continue;
                }

                foreach (['gross', 'discount', 'tax', 'charges', 'net'] as $field) {
                    $out[$key][$field] += (float) $row->{$field};
                }
                $out[$key]['receipts'] += (int) $row->receipts;
                $out[$key]['discounted'] += (int) $row->discounted;
                // discount of 30% of gross or more on one receipt
                $out[$key]['heavy'] += (int) $row->heavy;
            }

            ksort($out);

            return $out;
        });
    }

    /**
     * Receipts that did not become sales: voided, and booked but not delivered yet.
     *
     * @param  array<int, int>  $branches
     * @return array{void: array{receipts: int, amount: float}, open: array{receipts: int, amount: float}}
     */
    public function notSales(array $branches, string $from, string $to, string $basis): array
    {
        $empty = ['receipts' => 0, 'amount' => 0.0];

        return [
            'void' => $this->counts($branches, $from, $to, $basis, 'void')['all'] ?? $empty,
            'open' => $this->counts($branches, $from, $to, $basis, 'open')['all'] ?? $empty,
        ];
    }

    /**
     * Voided or booked-not-delivered receipts per group: count and amount.
     *
     * @param  array<int, int>  $branches
     * @return array<string, array{receipts: int, amount: float}>
     */
    public function counts(array $branches, string $from, string $to, string $basis, string $kind, string $group = 'all'): array
    {
        $status = $kind === 'void' ? self::VOID : $this->open($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $status], function () use ($branches, $from, $to, $basis, $group, $status) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, $basis, $status);
            $by = self::GROUPS[$group];

            return collect($this->select("SELECT {$by} AS grp, COUNT(*) AS receipts, COALESCE(SUM(r.total_amount + 0), 0) AS amount
                FROM ({$scope}) k JOIN sales_receipts r ON r.id = k.id GROUP BY grp", $bindings))
                ->mapWithKeys(fn ($row) => [(string) $row->grp => ['receipts' => (int) $row->receipts, 'amount' => (float) $row->amount]])
                ->all();
        });
    }

    /**
     * Refunds through the POS return screen (sales_return), which are not receipts.
     *
     * @param  array<int, int>  $branches
     */
    public function posReturns(array $branches, string $from, string $to, string $basis): float
    {
        return $this->cached(__FUNCTION__, func_get_args(), function () use ($branches, $from, $to, $basis) {
            $in = self::ids($branches);
            $date = $basis === 'opening' ? 'so.date' : 'DATE(sr.timestamp)';

            return (float) $this->select("
                SELECT COALESCE(SUM(sr.amount + 0), 0) AS amount
                FROM sales_return sr
                JOIN sales_opening so ON so.opening_id = sr.opening_id
                JOIN terminal_details t ON t.terminal_id = so.terminal_id
                WHERE t.branch_id IN ({$in}) AND {$date} BETWEEN ? AND ?", [$from, $to])[0]->amount;
        });
    }

    /**
     * Item lines of sales minus web returns, per product (or department / sub-department).
     *
     * @param  array<int, int>  $branches
     * @param  array{department?: ?string, search?: ?string}  $filters
     * @return array<int, array{id: int, name: string, code: ?string, department: ?string, qty: float, amount: float, receipts: int}>
     */
    public function items(array $branches, string $from, string $to, string $basis, string $group = 'product', array $filters = []): array
    {
        $sale = $this->sale($branches);

        return $this->cached(__FUNCTION__, [...func_get_args(), $sale], function () use ($branches, $from, $to, $basis, $group, $filters, $sale) {
            [$scope, $bindings] = $this->scope($branches, $from, $to, $basis, '('.$sale.' OR '.self::WEB_RETURN.')');

            [$key, $name, $extra] = match ($group) {
                'department' => ['g.department_id', 'MAX(dp.department_name)', 'NULL'],
                'sub_department' => ['g.sub_department_id', 'MAX(sd.sub_depart_name)', 'MAX(dp.department_name)'],
                default => ['d.item_code', 'MAX(g.product_name)', 'MAX(dp.department_name)'],
            };

            $where = '';

            if (filled($filters['department'] ?? null)) {
                $where .= ' AND (dp.department_name LIKE ? OR sd.sub_depart_name LIKE ?)';
                array_push($bindings, '%'.$filters['department'].'%', '%'.$filters['department'].'%');
            }

            if (filled($filters['search'] ?? null)) {
                $where .= ' AND (g.product_name LIKE ? OR g.item_code = ?)';
                array_push($bindings, '%'.$filters['search'].'%', $filters['search']);
            }

            $rows = $this->select("
                SELECT {$key} AS id, {$name} AS name, MAX(g.item_code) AS code, {$extra} AS department,
                    SUM(CASE WHEN r.status = 14 THEN -(d.total_qty + 0) ELSE d.total_qty + 0 END) AS qty,
                    SUM(CASE WHEN r.status = 14 THEN -(d.total_amount + 0) ELSE d.total_amount + 0 END) AS amount,
                    COUNT(DISTINCT CASE WHEN r.status <> 14 THEN r.id END) AS receipts
                FROM ({$scope}) k
                JOIN sales_receipts r ON r.id = k.id
                JOIN sales_receipt_details d ON d.receipt_id = r.id
                LEFT JOIN inventory_general g ON g.id = d.item_code
                LEFT JOIN inventory_department dp ON dp.department_id = g.department_id
                LEFT JOIN inventory_sub_department sd ON sd.sub_department_id = g.sub_department_id
                WHERE 1 = 1 {$where}
                GROUP BY {$key}", $bindings);

            return array_map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => (string) ($row->name ?? 'Unknown (deleted product)'),
                'code' => $group === 'product' && $row->code !== null ? (string) $row->code : null,
                'department' => $row->department !== null ? (string) $row->department : null,
                'qty' => round((float) $row->qty, 2),
                'amount' => round((float) $row->amount, 2),
                'receipts' => (int) $row->receipts,
            ], $rows);
        });
    }

    /**
     * Names for the ids a breakdown is grouped by.
     *
     * @param  array<int, int|string>  $ids
     * @return array<string, string>
     */
    public function names(string $group, array $ids, AssistantUser $user): array
    {
        $ids = array_values(array_filter($ids, fn ($id) => $id !== '' && $id !== null));

        return match ($group) {
            'branch' => collect($user->branchNames)->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all(),
            'terminal' => DB::table('terminal_details')->whereIn('terminal_id', $ids)->whereIn('branch_id', $user->branchIds)
                ->pluck('terminal_name', 'terminal_id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            'payment_mode' => DB::table('sales_payment')->pluck('payment_mode', 'payment_id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            'order_mode' => DB::table('sales_order_mode')->pluck('order_mode', 'order_mode_id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            'sales_person', 'user' => DB::table('user_details')->whereIn('id', $ids)->pluck('fullname', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            'channel' => ['0' => 'POS', '1' => 'Website'],
            'weekday' => ['1' => 'Sunday', '2' => 'Monday', '3' => 'Tuesday', '4' => 'Wednesday', '5' => 'Thursday', '6' => 'Friday', '7' => 'Saturday'],
            default => [],
        };
    }

    /** Which receipts count as sales for these branches' company. */
    public function sale(array $branches): string
    {
        return $this->rule($branches) === 'booked' ? self::BOOKED : self::SALE;
    }

    /** Booked-but-not-delivered receipts; none when every booked order already counts as a sale. */
    public function open(array $branches): string
    {
        return $this->rule($branches) === 'booked' ? '(1 = 0)' : self::OPEN;
    }

    /** delivered | booked, for the company of these branches. */
    public function rule(array $branches): string
    {
        $branch = (int) ($branches[0] ?? 0);
        $company = self::$companyOf[$branch] ??= (int) DB::table('branch')->where('branch_id', $branch)->value('company_id');

        return $this->ruleForCompany($company);
    }

    /** The company's setting, or, on auto, what its orders show (see detectRule). */
    public function ruleForCompany(int $companyId): string
    {
        $chosen = 'auto';

        try {
            $chosen = (string) (DB::table('ai_assistant_settings')->where('company_id', $companyId)->value('sale_rule') ?? 'auto');
        } catch (\Throwable) {
            // column not there yet (migration pending): auto
        }

        if (in_array($chosen, ['delivered', 'booked'], true)) {
            return $chosen;
        }

        return Cache::remember("ai-sale-rule:{$companyId}", 86400, fn () => $this->detectRule($companyId)['rule']);
    }

    /**
     * Auto: when nearly all orders still open (not Delivered) in the last 60 days are paid in full,
     * the business simply never marks orders delivered, and they are sales; otherwise (laundry,
     * delivery on credit) only delivered orders are.
     *
     * @return array{rule: string, open: int, paid: int}
     */
    public function detectRule(int $companyId): array
    {
        $branches = DB::table('branch')->where('company_id', $companyId)->pluck('branch_id')->all();
        $in = self::ids(array_map('intval', $branches));
        $row = $this->select("
            SELECT COUNT(*) AS open, SUM(COALESCE(g.receive_amount + 0, 0) >= (r.total_amount + 0) - 1) AS paid
            FROM sales_receipts r
            LEFT JOIN sales_account_general g
                ON g.account_id = (SELECT MAX(g2.account_id) FROM sales_account_general g2 WHERE g2.receipt_id = r.id)
            WHERE r.branch IN ({$in}) AND r.date >= ? AND r.date LIKE '____-__-__' AND ".self::OPEN, [now('Asia/Karachi')->subDays(60)->toDateString()])[0];

        $open = (int) $row->open;
        $paid = (int) $row->paid;

        return ['rule' => $open >= 20 && $paid >= 0.8 * $open ? 'booked' : 'delivered', 'open' => $open, 'paid' => $paid];
    }

    /**
     * The receipts in scope as (id, bdate), for the chosen basis and status.
     *
     * @param  array<int, int>  $branches
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected function scope(array $branches, string $from, string $to, string $basis, string $status): array
    {
        $in = self::ids($branches);

        $byReceipt = "SELECT r.id, r.date AS bdate FROM sales_receipts r
            WHERE r.branch IN ({$in}) AND r.date BETWEEN ? AND ? AND r.date LIKE '____-__-__' AND {$status}";

        if ($basis !== 'opening') {
            return [$byReceipt, [$from, $to]];
        }

        // The shift's date; receipts with no shift (website orders) by their own date.
        return ["
            SELECT r.id, so.date AS bdate
            FROM sales_opening so
            JOIN sales_receipts r ON r.opening_id = so.opening_id AND r.branch IN ({$in})
            WHERE so.terminal_id IN (SELECT terminal_id FROM terminal_details WHERE branch_id IN ({$in}))
              AND so.date BETWEEN ? AND ? AND so.date LIKE '____-__-__' AND {$status}
            UNION ALL
            {$byReceipt} AND (r.opening_id IS NULL OR r.opening_id = 0)", [$from, $to, $from, $to]];
    }

    /** @return array<int, object> */
    protected function select(string $sql, array $bindings): array
    {
        $seconds = max(1, (int) round((int) config('ai_assistant.query_timeout_ms') / 1000));

        // MariaDB: stops a runaway query instead of holding the chat (and the DB) past the request limit.
        return DB::select("SET STATEMENT max_statement_time = {$seconds} FOR {$sql}", $bindings);
    }

    /** Results kept for 10 minutes: a chat asks the same period again and again. */
    protected function cached(string $what, array $args, \Closure $work): mixed
    {
        return Cache::remember('ai-sales:'.$what.':'.md5(json_encode($args)), 600, $work);
    }

    /** @param  array<int, int>  $branches */
    protected static function ids(array $branches): string
    {
        return implode(',', array_map('intval', $branches ?: [0]));
    }
}
