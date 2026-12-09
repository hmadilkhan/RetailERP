<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\CustomerScope;
use App\Services\AiAssistant\SalesInsightService;
use Carbon\CarbonImmutable;

/** Finds sales orders by number, customer, date, amount or status (AI.7). */
class FindOrdersTool extends LookupTool
{
    public const NAME = 'find_orders';

    private const STATUSES = [
        'delivered' => SalesInsightService::SALE,
        'pending' => SalesInsightService::OPEN,
        'void' => SalesInsightService::VOID,
        'cancelled' => '(r.status = 5)',
        'returned' => '(r.status = 14)',
        'hold' => '(r.status IN (7, 8))',
    ];

    protected function description(): string
    {
        return 'Find sales orders (POS and website) by what the person remembers: an order or receipt number, a customer\'s name or mobile number, dates, an amount, a status, a branch. '
            .'Gives each match with date and time, branch, terminal, customer (name and mobile), status, order mode, payment, net amount, and a link to open the order. '
            .'Newest first. Use order_detail for one order\'s items and payments.';
    }

    protected function properties(): array
    {
        return [
            'number' => ['type' => 'string', 'description' => 'An order number (Order #), receipt number (Receipt #, e.g. 20261209145444), the terminal\'s own bill number, or a token number.'],
            'customer' => ['type' => 'string', 'description' => 'Part of a customer\'s name, or their mobile number.'],
            'from' => ['type' => 'string', 'description' => 'First date, Y-m-d (receipt date). Default: 30 days ago (90 when searching by number or customer).'],
            'to' => ['type' => 'string', 'description' => 'Last date, Y-m-d. Default: today.'],
            'status' => ['type' => 'string', 'enum' => ['any', ...array_keys(self::STATUSES)], 'description' => 'delivered = counted as a sale; pending = booked, not delivered yet; default any.'],
            'channel' => ['type' => 'string', 'enum' => ['any', 'pos', 'website'], 'description' => 'Default any.'],
            'min_amount' => ['type' => 'number', 'description' => 'Smallest net amount in rupees.'],
            'max_amount' => ['type' => 'number', 'description' => 'Largest net amount in rupees.'],
            'branch_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Only these branches (from This session). Default: all the person may see.'],
            'limit' => ['type' => 'integer', 'description' => 'Orders to return, 1 to 20 (default 10).'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $branches = self::branches($user, $input);
        $number = preg_replace('/[^0-9A-Za-z-]/', '', self::text($input, 'number', 40));
        $customer = self::text($input, 'customer', 60);
        $status = self::choice($input, 'status', ['any', ...array_keys(self::STATUSES)], 'any');
        $channel = self::choice($input, 'channel', ['any', 'pos', 'website'], 'any');
        $limit = self::int($input, 'limit', 10, 1, 20);

        $today = CarbonImmutable::now('Asia/Karachi');
        $searching = $number !== '' || $customer !== '';
        $from = isset($input['from']) && $input['from'] !== '' ? self::date($input, 'from') : $today->subDays($searching ? 89 : 29);
        $to = isset($input['to']) && $input['to'] !== '' ? self::date($input, 'to') : $today;

        if ($from > $to) {
            throw new ToolRefused('from is after to.');
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new ToolRefused('At most '.self::MAX_DAYS.' days in one call.');
        }

        $where = ['r.branch IN ('.self::ids($branches).')'];
        $bindings = [];

        // An order number is the table's own id: found wherever it is, if it is theirs.
        if ($number !== '' && ctype_digit($number) && strlen($number) <= 9) {
            $where[] = "(r.id = ? OR ((r.receipt_no = ? OR r.machine_terminal_count = ? OR r.order_reference_number = ?) AND r.date BETWEEN ? AND ?))";
            array_push($bindings, (int) $number, $number, $number, $number, $from->toDateString(), $to->toDateString());
        } else {
            $where[] = "r.date BETWEEN ? AND ? AND r.date LIKE '____-__-__'";
            array_push($bindings, $from->toDateString(), $to->toDateString());

            if ($number !== '') {
                $where[] = '(r.receipt_no = ? OR r.machine_terminal_count = ? OR r.order_reference_number = ? OR r.url_orderid = ?)';
                array_push($bindings, $number, $number, $number, $number);
            }
        }

        if ($customer !== '') {
            $ids = CustomerScope::search($user, $customer);

            if ($ids === []) {
                return self::json(['orders' => [], 'note' => "No customer of this company matches \"{$customer}\"."]);
            }

            $where[] = 'r.customer_id IN ('.self::ids($ids).')';
        }

        if ($status !== 'any') {
            $where[] = self::STATUSES[$status];
        }

        if ($channel !== 'any') {
            $where[] = $channel === 'website' ? 'r.web = 1' : '(r.web = 0 OR r.web IS NULL)';
        }

        foreach (['min_amount' => '>=', 'max_amount' => '<='] as $key => $op) {
            if (isset($input[$key]) && is_numeric($input[$key])) {
                $where[] = "(r.total_amount + 0) {$op} ?";
                $bindings[] = (float) $input[$key];
            }
        }

        $rows = self::select('
            SELECT r.id, r.receipt_no, r.machine_terminal_count, r.order_reference_number, r.date, r.time, r.branch, r.web, r.status, r.void_receipt,
                r.total_amount, r.actual_amount, r.total_item_qty, r.customer_id, r.delivery_date,
                c.name AS customer_name, c.mobile AS customer_mobile, t.terminal_name, m.order_mode, p.payment_mode
            FROM sales_receipts r
            LEFT JOIN customers c ON c.id = r.customer_id
            LEFT JOIN terminal_details t ON t.terminal_id = r.terminal_id
            LEFT JOIN sales_order_mode m ON m.order_mode_id = r.order_mode_id
            LEFT JOIN sales_payment p ON p.payment_id = r.payment_id
            WHERE '.implode(' AND ', $where).'
            ORDER BY r.id DESC
            LIMIT '.($limit + 1), $bindings);

        $more = count($rows) > $limit;

        return self::json([
            'searched' => array_filter([
                'dates' => $from->toDateString().' to '.$to->toDateString(),
                'number' => $number ?: null,
                'customer' => $customer ?: null,
                'status' => $status !== 'any' ? $status : null,
            ]),
            'orders' => collect(array_slice($rows, 0, $limit))->map(fn ($r) => array_filter([
                'order_id' => (int) $r->id,
                'receipt_no' => $r->receipt_no,
                'terminal_bill_no' => $r->machine_terminal_count ?: null,
                'token' => $r->order_reference_number ?: null,
                'date' => $r->date,
                'time' => $r->time,
                'branch' => self::branchName($user, $r->branch),
                'terminal' => $r->terminal_name,
                'channel' => (int) $r->web === 1 ? 'Website' : 'POS',
                'customer' => $r->customer_name,
                'mobile' => $r->customer_mobile ?: null,
                'status' => self::status($r),
                'order_mode' => $r->order_mode,
                'payment' => $r->payment_mode,
                'net_amount' => self::money($r->total_amount),
                'items_qty' => $r->total_item_qty !== null ? (float) $r->total_item_qty : null,
                'delivery_date' => $r->delivery_date ?: null,
                'link' => '/order-detail/'.(int) $r->id,
            ], fn ($v) => $v !== null && $v !== ''))->all(),
            'more_match' => $more ? 'More orders match: narrow by date, customer or amount.' : null,
        ]);
    }
}
