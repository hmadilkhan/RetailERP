<?php

namespace App\Services\OrderPunch;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Order Punch: ERP se seedha order (POS ki jagah). Purane Pre Order Booking form se alag:
 *  - status ka option: 1 Pending (POS booking jaisa) ya 4 Delivered (sale);
 *  - Delivered pe stock POS ki tarah katta hai (lot FEFO, branch.allow_negative_stock ho to minus) + stock report row,
 *    line ki total_cost kate hue lots ki cost se; Pending pe stock nahi chhedta;
 *  - Customer Credit (payment 3) pe customer_account row (POS add_cust_account jaisi); saath me advance (koi bhi payment
 *    type, default Card): receive_amount = advance, baaqi udhaar; ledger row credit = advance, payment_mode_id = advance
 *    ki type, received 0 — POS advance booking jaisa (dashboard "adv booking cash / card" isi se ginta hai);
 *  - terminal / shift user nahi chunta: user ka is branch ka web terminal aur us ka khula shift (OrderPunchShiftService);
 *    shift khula na ho to order nahi banta. Sales person nahi (POS jaisa 0).
 * Har value server pe dobara jaanchi / ginni jati hai — browser ka total nahi maana jata.
 */
class OrderPunchService
{
    public const STATUSES = [1 => 'Pending', 4 => 'Delivered'];
    public const CREDIT_PAYMENT = 3;
    public const CARD_PAYMENT = 2;
    /** Order type ka field chhupa ho to (sales_order_mode 1 = TAKE AWAY) */
    public const TAKEAWAY_MODE = 1;
    /** ONLINE (website) aur REMINDER yahan se nahi */
    private const HIDDEN_MODES = [4, 9];

    /** Is user ki branches (order::allowedBranchIds jaisa scope) */
    public function branches(int $companyId, int $roleId, int $userId, $sessionBranch): Collection
    {
        $query = DB::table('branch')->where('company_id', $companyId)->where('status_id', 1);

        if (!in_array($roleId, [1, 2, 17, 19, 20, 10], true)) {
            $own = DB::table('user_branches')->where('user_id', $userId)->pluck('branch_id')->push($sessionBranch);
            $query->whereIn('branch_id', $own);
        }

        return $query->orderBy('branch_name')->get(['branch_id', 'branch_name']);
    }

    public function orderModes(): Collection
    {
        return DB::table('sales_order_mode')->whereNotIn('order_mode_id', self::HIDDEN_MODES)
            ->orderBy('order_mode_id')->get(['order_mode_id', 'order_mode']);
    }

    public function payments(): Collection
    {
        return DB::table('sales_payment')->orderBy('payment_id')->get(['payment_id', 'payment_mode']);
    }

    public function taxes(int $companyId): Collection
    {
        return DB::table('taxes')->where('company_id', $companyId)->where('status_id', 1)->where('show_in_pos', 1)
            ->get(['id', 'name', 'value']);
    }

    /** Company ke customers: customers.company_id ya company ke kisi user ka banaya hua (company_id kai jagah khali) */
    private function customerScope(int $companyId)
    {
        return DB::table('customers')
            ->where('status_id', 1)
            ->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)
                    ->orWhereIn('user_id', DB::table('user_authorization')->where('company_id', $companyId)->select('user_id'));
            });
    }

    public function walkInCustomer(int $companyId): ?object
    {
        return $this->customerScope($companyId)
            ->whereRaw("REPLACE(REPLACE(LOWER(name), '-', ''), ' ', '') LIKE 'walkin%'")
            ->orderBy('id')->first(['id', 'name', 'mobile']);
    }

    public function searchCustomers(int $companyId, string $term): Collection
    {
        $term = trim($term);
        if ($term === '') {
            return collect();
        }
        $like = str_replace(['%', '_'], ['\%', '\_'], $term) . '%';

        return $this->customerScope($companyId)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('mobile', 'like', $like))
            ->orderBy('name')->limit(10)->get(['id', 'name', 'mobile']);
    }

    public function findCustomer(int $companyId, int $customerId): ?object
    {
        return $this->customerScope($companyId)->where('id', $customerId)->first(['id', 'name', 'mobile']);
    }

    /** Naya customer — CustomersController::store jaisa (opening balance 0 ki ledger row ke saath) */
    public function createCustomer(int $companyId, int $branchId, int $userId, string $name, string $mobile): object
    {
        $name = trim($name);
        $mobile = preg_replace('/\D/', '', $mobile);
        if ($name === '') {
            throw new RuntimeException('Please enter the customer name.');
        }
        if ($mobile !== '' && $this->customerScope($companyId)->where('mobile', $mobile)->exists()) {
            throw new RuntimeException('A customer with this mobile number already exists. Search it instead.');
        }

        $branch = DB::table('branch')->where('branch_id', $branchId)->where('company_id', $companyId)->first(['country_id', 'city_id']);
        $now = date('Y-m-d H:i:s');

        return DB::transaction(function () use ($companyId, $branchId, $userId, $name, $mobile, $branch, $now) {
            $id = DB::table('customers')->insertGetId([
                'user_id' => $userId,
                'branch_id' => $branchId ?: null,
                'status_id' => 1,
                'country_id' => $branch->country_id ?? 170,
                'city_id' => (int) ($branch->city_id ?? 0),
                'name' => $name,
                'mobile' => $mobile,
                'slug' => strtolower(Str::random(4)),
                'company_id' => $companyId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('customer_account')->insert([
                'cust_id' => $id,
                'receipt_no' => 0,
                'total_amount' => 0,
                'debit' => 0,
                'credit' => 0,
                'balance' => 0,
                'narration' => 'Opening Balance',
                'terminal_id' => 1,
                'payment_mode_id' => 1,
                'received' => 0,
                'opening_id' => 1,
                'user_id' => $userId,
            ]);

            return (object) ['id' => $id, 'name' => $name, 'mobile' => $mobile];
        });
    }

    /** Company ke products + retail price + is branch ka stock */
    public function searchProducts(int $companyId, int $branchId, string $term): Collection
    {
        $term = trim($term);
        if ($term === '') {
            return collect();
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';

        return DB::table('inventory_general as g')
            ->join('inventory_price as p', function ($j) {
                $j->on('p.product_id', '=', 'g.id')->where('p.status_id', 1);
            })
            ->where('g.company_id', $companyId)->where('g.status', 1)
            ->where(fn ($q) => $q->where('g.product_name', 'like', $like)->orWhere('g.item_code', 'like', $like))
            ->orderByRaw('g.item_code = ? DESC', [$term])
            ->orderBy('g.product_name')
            ->limit(12)
            ->get([
                'g.id', 'g.item_code', 'g.product_name', 'p.retail_price',
                DB::raw('(SELECT IFNULL(SUM(s.balance), 0) FROM inventory_stock s WHERE s.product_id = g.id AND s.branch_id = ' . (int) $branchId . ') AS stock'),
            ]);
    }

    public function product(int $companyId, int $productId): ?object
    {
        return DB::table('inventory_general as g')
            ->leftJoin('inventory_price as p', function ($j) {
                $j->on('p.product_id', '=', 'g.id')->where('p.status_id', 1);
            })
            ->where('g.company_id', $companyId)->where('g.status', 1)->where('g.id', $productId)
            ->first(['g.id', 'g.item_code', 'g.product_name', 'p.retail_price']);
    }

    /** Totals — screen aur save dono yahi ginte hain */
    public static function totals(array $items, string $discountType, $discountValue, float $taxRate): array
    {
        $subTotal = 0.0;
        foreach ($items as $item) {
            $subTotal += round((float) $item['price'] * (float) $item['qty'], 2);
        }

        $value = max(0, (float) $discountValue);
        $discount = $discountType === 'percent' ? round($subTotal * min($value, 100) / 100, 2) : min($value, $subTotal);
        $tax = round(($subTotal - $discount) * max(0, $taxRate) / 100, 2);

        return [
            'subTotal' => round($subTotal, 2),
            'discount' => round($discount, 2),
            'discountPercent' => $discountType === 'percent' ? min($value, 100) : null,
            'tax' => $tax,
            'total' => round($subTotal - $discount + $tax, 2),
        ];
    }

    /**
     * $in: company_id, user_id, allowed_branch_ids[], branch_id, order_mode_id, payment_id,
     *      customer_id, status (1|4), items[] (product_id, qty, price, note), discount_type (amount|percent), discount_value, tax_id,
     *      advance_amount, advance_payment_id (sirf Customer Credit pe)
     * Terminal = user ka is branch ka web terminal, opening = us ka khula shift.
     * @return int sales_receipts.id
     */
    public function place(array $in): int
    {
        $companyId = (int) $in['company_id'];
        $branchId = (int) $in['branch_id'];
        $userId = (int) $in['user_id'];
        $status = (int) $in['status'];
        $paymentId = (int) $in['payment_id'];

        if (!in_array($branchId, array_map('intval', $in['allowed_branch_ids'] ?? []), true)) {
            throw new RuntimeException('Please select a branch.');
        }
        $shifts = app(OrderPunchShiftService::class);
        $terminal = $shifts->terminal($companyId, $branchId, $userId);
        if (!$terminal || !$shifts->openShift((int) $terminal->terminal_id)) {
            throw new RuntimeException('Open your shift first.');
        }
        $terminalId = (int) $terminal->terminal_id;
        if (!isset(self::STATUSES[$status])) {
            throw new RuntimeException('Please select the order status.');
        }
        if (!$this->orderModes()->contains('order_mode_id', (int) $in['order_mode_id'])) {
            throw new RuntimeException('Please select the order type.');
        }
        if (!$this->payments()->contains('payment_id', $paymentId)) {
            throw new RuntimeException('Please select the payment.');
        }
        if (!$this->findCustomer($companyId, (int) $in['customer_id'])) {
            throw new RuntimeException('Please select a customer.');
        }

        $taxRate = 0.0;
        if (!empty($in['tax_id'])) {
            $tax = $this->taxes($companyId)->firstWhere('id', (int) $in['tax_id']);
            if (!$tax) {
                throw new RuntimeException('Please select a valid tax.');
            }
            $taxRate = (float) $tax->value;
        }

        $lines = [];
        foreach ($in['items'] ?? [] as $item) {
            $product = $this->product($companyId, (int) ($item['product_id'] ?? 0));
            $qty = (float) ($item['qty'] ?? 0);
            $price = (float) ($item['price'] ?? 0);
            if (!$product) {
                throw new RuntimeException('One of the items is not a product of this company.');
            }
            if ($qty <= 0 || $price < 0) {
                throw new RuntimeException('Check the quantity and price of ' . $product->product_name . '.');
            }
            $lines[] = [
                'product' => $product,
                'qty' => $qty,
                'price' => $price,
                'note' => mb_substr(trim((string) ($item['note'] ?? '')), 0, 250),
            ];
        }
        if (empty($lines)) {
            throw new RuntimeException('Please add at least one item.');
        }

        $discountType = ($in['discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
        $totals = self::totals($lines, $discountType, $in['discount_value'] ?? 0, $taxRate);
        $received = $totals['total'];
        $advanceMode = $paymentId;
        if ($paymentId === self::CREDIT_PAYMENT) {
            $advance = trim((string) ($in['advance_amount'] ?? ''));
            if ($advance !== '' && (!is_numeric($advance) || (float) $advance < 0)) {
                throw new RuntimeException('Please enter a valid advance amount.');
            }
            $received = round((float) $advance, 2);
            if ($received - $totals['total'] > 0.001) {
                throw new RuntimeException('Advance cannot be more than the order total.');
            }
            $advanceMode = self::CREDIT_PAYMENT;
            if ($received > 0) {
                $advanceMode = (int) ($in['advance_payment_id'] ?? 0);
                if ($advanceMode === self::CREDIT_PAYMENT || !$this->payments()->contains('payment_id', $advanceMode)) {
                    throw new RuntimeException('Please select how the advance was paid.');
                }
            }
        }

        return DB::transaction(function () use ($in, $companyId, $branchId, $terminalId, $status, $paymentId, $taxRate, $lines, $totals, $received, $advanceMode, $shifts) {
            $now = date('Y-m-d H:i:s');
            // Terminal row lock: is terminal ke orders ek ke baad ek — receipt no dohraya na jaye, shift isi dauran band na ho
            DB::table('terminal_details')->where('terminal_id', $terminalId)->lockForUpdate()->first();
            $openingId = $shifts->openShift($terminalId)->opening_id ?? null;
            if (!$openingId) {
                throw new RuntimeException('Your shift was closed. Open a new shift to continue.');
            }

            $orderId = DB::table('sales_receipts')->insertGetId([
                'receipt_no' => $this->receiptNo($terminalId),
                'opening_id' => $openingId,
                'order_mode_id' => (int) $in['order_mode_id'],
                'userid' => (int) $in['user_id'],
                'customer_id' => (int) $in['customer_id'],
                'payment_id' => $paymentId,
                'actual_amount' => $totals['subTotal'],
                'total_amount' => $totals['total'],
                'total_item_qty' => array_sum(array_column($lines, 'qty')),
                'is_sale_return' => 0,
                'status' => $status,
                'branch' => $branchId,
                'terminal_id' => $terminalId,
                'sales_person_id' => 0, // POS jaisa: koi nahi = 0 (order-detail NULL pe girta hai)
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
                'void_receipt' => 0,
                'order_delivery_date' => $status === 4 ? date('Y-m-d') : null,
            ]);

            $taxable = $totals['subTotal'] - $totals['discount'];
            foreach ($lines as $line) {
                $lineTotal = round($line['price'] * $line['qty'], 2);
                // Tax line pe uske hisse ke mutabiq (discount ke baad)
                $lineTax = $totals['subTotal'] > 0 ? round($totals['tax'] * $lineTotal / $totals['subTotal'], 2) : 0;
                $cost = $status === 4
                    ? $this->deductStock($branchId, (int) $line['product']->id, $line['qty'], $orderId, $lineTotal, $now)
                    : 0;

                DB::table('sales_receipt_details')->insert([
                    'receipt_id' => $orderId,
                    'item_code' => (int) $line['product']->id,
                    'total_qty' => $line['qty'],
                    'total_amount' => $lineTotal,
                    'is_sale_return' => 0,
                    'status' => 1,
                    'total_cost' => $cost,
                    'discount' => 0,
                    'note' => $line['note'],
                    'item_name' => $line['product']->product_name,
                    'item_price' => $line['price'],
                    'taxrate' => $taxRate,
                    'taxamount' => $lineTax,
                ]);
            }

            $balance = round($totals['total'] - $received, 2);
            DB::table('sales_account_general')->insert([
                'receipt_id' => $orderId,
                'receive_amount' => $received,
                'amount_paid_back' => 0,
                'total_amount' => $totals['total'],
                'balance_amount' => $balance,
                'status' => $balance == 0 ? 1 : 0,
            ]);

            DB::table('sales_account_subdetails')->insert([
                'receipt_id' => $orderId,
                'discount_amount' => $totals['discount'],
                'discount_percentage' => $totals['discountPercent'],
                'sales_tax_amount' => $totals['tax'],
                'service_tax_amount' => 0,
                'delivery_charges_amount' => 0,
                'srb' => 0,
            ]);

            if ($paymentId === self::CREDIT_PAYMENT) {
                // Customer row lock: ek hi customer ke do credit order ek saath hon to running balance ghalat na ho
                DB::table('customers')->where('id', (int) $in['customer_id'])->lockForUpdate()->first();
                $last = DB::table('customer_account')->where('cust_id', (int) $in['customer_id'])->orderByDesc('cust_account_id')->value('balance');
                DB::table('customer_account')->insert([
                    'cust_id' => (int) $in['customer_id'],
                    'receipt_no' => $orderId,
                    'total_amount' => $totals['total'],
                    'debit' => 0,
                    'credit' => $received, // advance (0 = poora udhaar); customer ka baaqi = total_amount − credit
                    'balance' => (float) $last + $totals['total'] - $received,
                    'terminal_id' => $terminalId,
                    'payment_mode_id' => $advanceMode, // advance ki type (1 cash, 2 card …), advance na ho to 3
                    'received' => 0,
                    'opening_id' => (int) $openingId,
                    'user_id' => (int) $in['user_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('sales_online_order_status')->insert([
                'order_id' => $orderId,
                'status_id' => $status,
                'branch_id' => $branchId,
                'user_id' => (int) $in['user_id'],
                'comments' => 'Order Punch',
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
            ]);
            DB::table('orders_logs')->insert(['order_id' => $orderId, 'status_id' => $status, 'date' => $now]);

            return $orderId;
        });
    }

    /** POS jaisa receipt no (YmdHis), terminal pe dohraya na jaye */
    private function receiptNo(int $terminalId): string
    {
        $time = time();
        for ($i = 0; $i < 60; $i++) {
            $no = date('YmdHis', $time + $i);
            if (!DB::table('sales_receipts')->where('terminal_id', $terminalId)->where('receipt_no', $no)->exists()) {
                return $no;
            }
        }

        return date('YmdHis') . random_int(10, 99);
    }

    /**
     * Webservice invent_stock_detection jaisa: lots (status 1 / 3) FEFO tarteeb se; lots khatam aur qty bachi to
     * branch.allow_negative_stock = 1 pe aakhri lot minus me (status 2), warna baqi qty chhod di (POS bhi yahi karta).
     * Stock report me 'Sales' row; POS terminals ko stock dobara lene ka ishara. @return line ki cost
     */
    private function deductStock(int $branchId, int $productId, float $qty, int $orderId, float $lineTotal, string $now): float
    {
        $lots = DB::select(
            'SELECT stock_id, balance, cost_price FROM inventory_stock WHERE product_id = ? AND branch_id = ? AND status_id IN (1, 3) AND balance > 0'
            . \Custom_Helper::lotOrder() . ' FOR UPDATE',
            [$productId, $branchId]
        );

        $left = $qty;
        $cost = 0.0;
        foreach ($lots as $lot) {
            if ($left <= 0.0001) {
                break;
            }
            $take = min($left, (float) $lot->balance);
            $newBalance = (float) $lot->balance - $take;
            DB::table('inventory_stock')->where('stock_id', $lot->stock_id)
                ->update($newBalance > 0.0001 ? ['balance' => $newBalance, 'status_id' => 1] : ['balance' => 0, 'status_id' => 2]);
            $cost += $take * (float) $lot->cost_price;
            $left -= $take;
        }

        if ($left > 0.0001) {
            $lastCost = (float) DB::table('inventory_stock')->where('product_id', $productId)->where('branch_id', $branchId)->orderByDesc('stock_id')->value('cost_price');
            $cost += $left * $lastCost;

            if ((int) DB::table('branch')->where('branch_id', $branchId)->value('allow_negative_stock') === 1) {
                $row = DB::table('inventory_stock')->where('product_id', $productId)->where('branch_id', $branchId)->where('balance', '<', 0)->orderByDesc('stock_id')->first()
                    ?? DB::table('inventory_stock')->where('product_id', $productId)->where('branch_id', $branchId)->orderByDesc('stock_id')->first();
                if ($row) {
                    DB::table('inventory_stock')->where('stock_id', $row->stock_id)->update(['balance' => (float) $row->balance - $left, 'status_id' => 2]);
                }
            }
        }

        $lastStock = DB::selectOne(
            'SELECT stock FROM inventory_stock_report_table WHERE stock_report_id = (SELECT MAX(stock_report_id) FROM inventory_stock_report_table WHERE product_id = ?)',
            [$productId]
        );
        DB::table('inventory_stock_report_table')->insert([
            'date' => $now,
            'product_id' => $productId,
            'foreign_id' => $orderId,
            'branch_id' => $branchId,
            'qty' => $qty,
            'stock' => (float) ($lastStock->stock ?? 0) - $qty,
            'cost' => round($cost, 2),
            'retail' => $lineTotal,
            'narration' => 'Sales',
        ]);

        // POS ko stock dobara lene ka ishara — sirf asli devices (web terminal koi app nahi uthati)
        foreach (DB::table('terminal_details')->where('branch_id', $branchId)->where('status_id', 1)->where('terminal_type', '!=', OrderPunchShiftService::WEB)->pluck('terminal_id') as $terminal) {
            DB::table('inventory_download_status')->insert([
                'branchId' => $branchId,
                'terminalId' => $terminal,
                'productId' => $productId,
                'status' => 1,
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
            ]);
        }

        return round($cost, 2);
    }
}
