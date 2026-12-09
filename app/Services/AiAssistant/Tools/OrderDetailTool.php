<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;

/** One order in full: items, amounts, payments received, who rang it up, its status history (AI.7). */
class OrderDetailTool extends LookupTool
{
    public const NAME = 'order_detail';

    private const MAX_LINES = 60;

    protected function description(): string
    {
        return 'One sales order in full: customer (name, mobile), branch, terminal, cashier, sales person, order mode, payment mode, status (void reason), dates, '
            .'items (name, qty, price, line total), gross, discount, tax, charges, net, amount received and still due, and its status history. '
            .'Give order_id (from find_orders), or a receipt number.';
    }

    protected function properties(): array
    {
        return [
            'order_id' => ['type' => 'integer', 'description' => 'The order\'s id (order_id from find_orders, "Order #" on screen).'],
            'receipt_no' => ['type' => 'string', 'description' => 'Or the receipt number (Receipt #).'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $id = self::int($input, 'order_id', 0, 0, PHP_INT_MAX);
        $receiptNo = preg_replace('/[^0-9A-Za-z-]/', '', self::text($input, 'receipt_no', 40));

        if ($id === 0 && $receiptNo === '') {
            throw new ToolRefused('Give order_id or receipt_no; find_orders finds an order by other details.');
        }

        $in = self::ids($user->branchIds);
        $rows = self::select("
            SELECT r.*, c.name AS customer_name, c.mobile AS customer_mobile, c.slug AS customer_slug, t.terminal_name, m.order_mode, p.payment_mode,
                u.fullname AS cashier, sp.fullname AS sales_person
            FROM sales_receipts r
            LEFT JOIN customers c ON c.id = r.customer_id
            LEFT JOIN terminal_details t ON t.terminal_id = r.terminal_id
            LEFT JOIN sales_order_mode m ON m.order_mode_id = r.order_mode_id
            LEFT JOIN sales_payment p ON p.payment_id = r.payment_id
            LEFT JOIN user_details u ON u.id = r.userid
            LEFT JOIN user_details sp ON sp.id = r.sales_person_id
            WHERE r.branch IN ({$in}) AND ".($id > 0 ? 'r.id = ?' : 'r.receipt_no = ?').'
            ORDER BY r.id DESC LIMIT 2', [$id > 0 ? $id : $receiptNo]);

        if ($rows === []) {
            throw new ToolRefused('No order with that '.($id > 0 ? 'id' : 'receipt number').' in the branches this login may see.');
        }

        $r = $rows[0];
        // A receipt can have two subdetail rows: the last one counts (CLAUDE.md).
        $sub = self::select('SELECT * FROM sales_account_subdetails WHERE id = (SELECT MAX(id) FROM sales_account_subdetails WHERE receipt_id = ?)', [$r->id])[0] ?? null;
        $general = self::select('SELECT receive_amount, amount_paid_back, balance_amount FROM sales_account_general WHERE receipt_id = ? ORDER BY account_id DESC LIMIT 1', [$r->id])[0] ?? null;
        $received = (float) (self::select('SELECT SUM(received) AS received FROM customer_account WHERE receipt_no = ?', [$r->id])[0]->received ?? 0);

        $lines = self::select('
            SELECT d.item_name, d.total_qty, d.item_price, d.total_amount, d.discount, d.note, g.product_name, g.item_code
            FROM sales_receipt_details d
            LEFT JOIN inventory_general g ON g.id = d.item_code
            WHERE d.receipt_id = ?
            ORDER BY d.receipt_detail_id
            LIMIT '.(self::MAX_LINES + 1), [$r->id]);

        $history = self::select('
            SELECT s.date, s.time, s.status_id, s.comments, u.fullname
            FROM sales_online_order_status s
            LEFT JOIN user_details u ON u.id = s.user_id
            WHERE s.order_id = ?
            ORDER BY s.id DESC LIMIT 15', [$r->id]);

        $net = (float) $r->total_amount;
        $discount = (float) ($sub->discount_amount ?? 0);
        // FBR tax, else SRB, as the order screen shows it.
        $tax = (float) ($sub->sales_tax_amount ?? 0) > 0 ? (float) $sub->sales_tax_amount : (float) ($sub->srb ?? 0);
        $charges = (float) ($sub->delivery_charges_amount ?? 0);
        // Gross is missing before 2023: worked back from the net (CLAUDE.md).
        $gross = $r->actual_amount !== null && $r->actual_amount !== '' ? (float) $r->actual_amount : $net + $discount - $tax - $charges;
        $paid = (float) ($general->receive_amount ?? 0) + $received;

        return self::json(array_filter([
            'order_id' => (int) $r->id,
            'receipt_no' => $r->receipt_no,
            'terminal_bill_no' => $r->machine_terminal_count ?: null,
            'token' => $r->order_reference_number ?: null,
            'date' => $r->date,
            'time' => $r->time,
            'branch' => self::branchName($user, $r->branch),
            'terminal' => $r->terminal_name,
            'channel' => (int) $r->web === 1 ? 'Website (web order '.$r->url_orderid.')' : 'POS',
            'cashier' => $r->cashier,
            'sales_person' => $r->sales_person,
            'customer' => $r->customer_name,
            'mobile' => $r->customer_mobile ?: null,
            'status' => self::status($r),
            'void_reason' => $r->void_reason ?: null,
            'order_mode' => $r->order_mode,
            'payment' => $r->payment_mode,
            'delivery_date' => $r->delivery_date ?: null,
            'amounts' => [
                'gross' => self::money($gross),
                'discount' => self::money($discount),
                'tax' => self::money($tax),
                'charges' => self::money($charges),
                'net' => self::money($net),
                'received' => self::money($paid),
                // Only a Customer Credit order is owed, as the order screen works it out.
                'balance_due' => self::money((int) $r->payment_id === 3 ? max(0, $net - $paid) : 0),
            ],
            'items' => collect(array_slice($lines, 0, self::MAX_LINES))->map(fn ($l) => array_filter([
                'item' => $l->product_name ?: $l->item_name,
                'code' => $l->item_code ?: null,
                'qty' => (float) $l->total_qty,
                'price' => self::money($l->item_price),
                'line_total' => self::money($l->total_amount),
                'discount' => (float) $l->discount ? self::money($l->discount) : null,
                'note' => $l->note ?: null,
            ], fn ($v) => $v !== null))->all(),
            'more_items' => count($lines) > self::MAX_LINES ? 'Only the first '.self::MAX_LINES.' lines are listed.' : null,
            'status_history' => collect($history)->map(fn ($h) => trim("{$h->date} {$h->time} ".(self::STATUS[(int) $h->status_id] ?? "status {$h->status_id}")
                .($h->fullname ? " by {$h->fullname}" : '').($h->comments ? " — {$h->comments}" : '')))->all() ?: null,
            'link' => '/order-detail/'.(int) $r->id,
            'customer_link' => $r->customer_slug ? '/ledgerDetails/'.$r->customer_slug : null,
        ], fn ($v) => $v !== null && $v !== ''));
    }
}
