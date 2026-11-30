<?php

namespace App\Services\Orders;

use App\order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Orders View: jis POS order pe customer nahi (customer_id = 0) us pe customer lagana.
 *
 * - Sirf khali order (customer_id 0 / NULL), website order nahi.
 * - Order ki branch user ki allowed branches me ho (Orders View wala qaida).
 * - Customer usi company ka aur active ho.
 * - Order ki customer_account rows (receipt_no = order id, same terminal — sale + baad ki wasooli)
 *   naye customer pe; dono customers ka running `balance` us row ke hisse se theek.
 */
class OrderCustomerService
{
    public const MIN_SEARCH = 3;
    public const LIMIT = 20;

    public function __construct(private order $orders)
    {
    }

    /** Order (branch allowed ho to), warna null. */
    public function order(int $orderId): ?object
    {
        $order = DB::table('sales_receipts as r')
            ->join('branch as b', 'b.branch_id', '=', 'r.branch')
            ->where('r.id', $orderId)
            ->first(['r.id', 'r.branch', 'r.terminal_id', 'r.customer_id', 'r.web', 'r.payment_id', 'r.total_amount', 'r.receipt_no', 'b.branch_name', 'b.company_id']);

        if (!$order || (int) $order->company_id !== (int) session('company_id')) {
            return null;
        }
        if (!$this->orders->allowedBranchIds()->contains((int) $order->branch)) {
            return null;
        }

        return $order;
    }

    public static function needsCustomer(object $order): bool
    {
        return empty($order->customer_id) && (int) ($order->web ?? 0) !== 1;
    }

    /** Order ki customer_account rows (sale + wasooli). */
    public function ledgerRows(object $order)
    {
        return DB::table('customer_account')
            ->where('receipt_no', $order->id)
            ->where('terminal_id', $order->terminal_id)
            ->orderBy('cust_account_id')
            ->get(['cust_account_id', 'cust_id', 'total_amount', 'credit', 'balance']);
    }

    /**
     * Mobile (digits) ya naam se customers — order ki branch ke, ya $allBranches = poori company.
     * Branch = customers.branch_id ya banane wale user ki branch (user_authorization).
     */
    public function search(object $order, string $term, bool $allBranches = false): array
    {
        $term = trim($term);
        $digits = preg_replace('/\D+/', '', $term);
        $isNumber = $digits !== '' && strlen($digits) >= strlen(preg_replace('/\s+/', '', $term)) - 1;

        if ($isNumber) {
            // 0300…, 92300…, +92 300… sab milein: aage ka 92 / 0 hata kar
            $core = preg_replace('/^(0092|92|0)/', '', $digits);
            if (strlen($core) < self::MIN_SEARCH) {
                return [];
            }
            $match = ['a.mobile LIKE ?', ['%' . $core . '%']];
        } else {
            if (mb_strlen($term) < self::MIN_SEARCH) {
                return [];
            }
            $match = ['a.name LIKE ?', ['%' . addcslashes($term, '%_\\') . '%']];
        }

        $companyId = (int) $order->company_id;
        $branchId = (int) $order->branch;

        if ($allBranches) {
            $scope = '(a.company_id = ? OR EXISTS (SELECT 1 FROM user_authorization ua WHERE ua.user_id = a.user_id AND ua.company_id = ?))';
            $scopeBindings = [$companyId, $companyId];
        } else {
            $scope = '(a.branch_id = ? OR EXISTS (SELECT 1 FROM user_authorization ua WHERE ua.user_id = a.user_id AND ua.branch_id = ?))';
            $scopeBindings = [$branchId, $branchId];
        }

        $rows = DB::select("
            SELECT a.id, a.name, a.mobile,
                COALESCE(
                    (SELECT br.branch_name FROM branch br WHERE br.branch_id = a.branch_id AND a.branch_id > 0),
                    (SELECT br.branch_name FROM user_authorization ua JOIN branch br ON br.branch_id = ua.branch_id
                      WHERE ua.user_id = a.user_id ORDER BY ua.branch_id LIMIT 1)
                ) AS branch_name,
                (SELECT COUNT(*) FROM sales_receipts sr WHERE sr.customer_id = a.id) AS orders
            FROM customers a
            WHERE a.status_id = 1 AND {$scope} AND {$match[0]}
            ORDER BY a.id DESC
            LIMIT " . self::LIMIT,
            array_merge($scopeBindings, $match[1])
        );

        return array_map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => $r->name,
            'mobile' => $r->mobile,
            'branch_name' => $r->branch_name,
            'orders' => (int) $r->orders,
        ], $rows);
    }

    /** Customer usi company ka (company_id ya banane wale user ki company) aur active. */
    private function companyCustomer(int $customerId, int $companyId): ?object
    {
        return DB::table('customers as a')
            ->where('a.id', $customerId)
            ->where('a.status_id', 1)
            ->where(function ($q) use ($companyId) {
                $q->where('a.company_id', $companyId)
                    ->orWhereExists(function ($s) use ($companyId) {
                        $s->select(DB::raw(1))->from('user_authorization as ua')
                            ->whereColumn('ua.user_id', 'a.user_id')
                            ->where('ua.company_id', $companyId);
                    });
            })
            ->first(['a.id', 'a.name', 'a.mobile']);
    }

    /**
     * @return array{customer: object, moved: int}
     */
    public function assign(int $orderId, int $customerId): array
    {
        $order = $this->order($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        $customer = $this->companyCustomer($customerId, (int) $order->company_id);
        if (!$customer) {
            throw new RuntimeException('Customer not found.');
        }

        return DB::transaction(function () use ($order, $customer) {
            $locked = DB::table('sales_receipts')->where('id', $order->id)->lockForUpdate()->first(['customer_id', 'web']);
            if (!self::needsCustomer($locked)) {
                throw new RuntimeException('This order already has a customer.');
            }

            DB::table('sales_receipts')->where('id', $order->id)->update(['customer_id' => $customer->id]);

            $moved = [];
            foreach ($this->ledgerRows($order) as $row) {
                if ((int) $row->cust_id === (int) $customer->id) {
                    continue;
                }
                $moved[] = ['id' => $row->cust_account_id, 'from' => $row->cust_id, 'balance' => $row->balance];
                $this->moveLedgerRow((int) $row->cust_account_id, (int) $customer->id);
            }

            Log::info('Order customer assigned', [
                'order_id' => $order->id,
                'customer_id' => $customer->id,
                'user_id' => auth()->id(),
                'ledger_rows' => $moved,
            ]);

            return ['customer' => $customer, 'moved' => count($moved)];
        });
    }

    /**
     * Ek customer_account row doosre customer pe. Running balance = pichli row ka balance + is row ka
     * hissa (POS: + credit) — isliye hissa purane customer ki pichli row se nikal kar, purane ke
     * baad wali rows se ghatate aur naye ke baad wali rows me jodte hain.
     */
    private function moveLedgerRow(int $rowId, int $toCustomer): void
    {
        $row = DB::table('customer_account')->where('cust_account_id', $rowId)->lockForUpdate()->first();
        $from = (int) $row->cust_id;

        if ($from > 0) {
            $prevFrom = DB::table('customer_account')->where('cust_id', $from)
                ->where('cust_account_id', '<', $rowId)->orderByDesc('cust_account_id')->value('balance');
            $share = (float) $row->balance - (float) ($prevFrom ?? 0);
        } else {
            $share = (float) $row->credit;
        }

        $prevTo = DB::table('customer_account')->where('cust_id', $toCustomer)
            ->where('cust_account_id', '<', $rowId)->orderByDesc('cust_account_id')->value('balance');

        DB::table('customer_account')->where('cust_account_id', $rowId)->update([
            'cust_id' => $toCustomer,
            'balance' => (float) ($prevTo ?? 0) + $share,
        ]);

        if ($share != 0.0) {
            $amount = sprintf('%.4F', $share);
            if ($from > 0) {
                DB::table('customer_account')->where('cust_id', $from)->where('cust_account_id', '>', $rowId)
                    ->update(['balance' => DB::raw("balance - ({$amount})")]);
            }
            DB::table('customer_account')->where('cust_id', $toCustomer)->where('cust_account_id', '>', $rowId)
                ->update(['balance' => DB::raw("balance + ({$amount})")]);
        }
    }
}
