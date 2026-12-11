<?php

namespace App\Services\OrderPunch;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Order Punch ka shift — POS jaisa, magar device ke baghair:
 *  - har user ka har branch me apna web terminal (terminal_details.terminal_type = 'web'), pehli baar shift kholte waqt khud banta hai;
 *  - shift = sales_opening (user, opening cash, status 1) → band = sales_closing (closing cash) + status 2
 *    (webservice sales_openning / sales_closing jaisa), taake shift-wise orders, declaration, dashboard sab POS shift ki tarah.
 * Ek terminal pe ek waqt me ek hi khula shift. Expected cash = opening + Cash orders + Customer Credit pe cash advance.
 */
class OrderPunchShiftService
{
    public const WEB = 'web';

    /** User ka is branch ka web terminal (bana hua ho aur active ho), warna null */
    public function terminal(int $companyId, int $branchId, int $userId): ?object
    {
        return DB::table('order_punch_terminals as m')
            ->join('terminal_details as t', 't.terminal_id', '=', 'm.terminal_id')
            ->where('m.company_id', $companyId)->where('m.branch_id', $branchId)->where('m.user_id', $userId)
            ->where('t.branch_id', $branchId)->where('t.status_id', 1)->where('t.terminal_type', self::WEB)
            ->first(['t.terminal_id', 't.terminal_name']);
    }

    /** Na ho to banao: terminal_details (web) + users_sales_permission (TerminalManager jaisi) + mapping */
    public function ensureTerminal(int $companyId, int $branchId, int $userId): object
    {
        if ($terminal = $this->terminal($companyId, $branchId, $userId)) {
            return $terminal;
        }

        if (!DB::table('branch')->where('branch_id', $branchId)->where('company_id', $companyId)->where('status_id', 1)->exists()) {
            throw new RuntimeException('Please select a branch.');
        }

        return DB::transaction(function () use ($companyId, $branchId, $userId) {
            // Purani mapping jis ka terminal band / hat gaya — nayi banegi
            DB::table('order_punch_terminals')->where('branch_id', $branchId)->where('user_id', $userId)->delete();

            $user = DB::table('user_details')->where('id', $userId)->first(['fullname', 'username']);
            $name = mb_substr('Web - ' . (trim((string) ($user->fullname ?? '')) ?: ($user->username ?? $userId)), 0, 50);

            $terminalId = DB::table('terminal_details')->insertGetId([
                'branch_id' => $branchId,
                'terminal_name' => $name,
                'mac_address' => '',
                'serial_no' => '',
                'model_no' => 'Order Punch',
                'status_id' => 1,
                'terminal_type' => self::WEB,
            ]);

            DB::table('users_sales_permission')->insert([
                'user_id' => $userId,
                'terminal_id' => $terminalId,
                'ob' => 1, 'cb' => 1, 'manual_close' => 0,
                'cash_sale' => 1, 'card_sale' => 1, 'customer_credit_sale' => 1, 'cost' => 1,
                'r_cash' => 1, 'r_card' => 1, 'r_cheque' => 1, 'sale_return' => 1, 'discount' => 1,
                'cash_in' => 1, 'cash_out' => 1,
            ]);

            DB::table('order_punch_terminals')->insert([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'user_id' => $userId,
                'terminal_id' => $terminalId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return (object) ['terminal_id' => $terminalId, 'terminal_name' => $name];
        });
    }

    /** Terminal ka khula shift (sab se naya) */
    public function openShift(int $terminalId): ?object
    {
        return DB::table('sales_opening')->where('terminal_id', $terminalId)->where('status', 1)
            ->orderByDesc('opening_id')->first(['opening_id', 'user_id', 'balance', 'date', 'time']);
    }

    /** User ka is branch me khula shift, warna null */
    public function current(int $companyId, int $branchId, int $userId): ?object
    {
        $terminal = $this->terminal($companyId, $branchId, $userId);

        return $terminal ? $this->openShift((int) $terminal->terminal_id) : null;
    }

    public function open(int $companyId, int $branchId, int $userId, $openingCash): object
    {
        $cash = (float) $openingCash;
        if (!is_numeric($openingCash) || $cash < 0) {
            throw new RuntimeException('Please enter the opening cash (0 if none).');
        }

        $terminal = $this->ensureTerminal($companyId, $branchId, $userId);

        return DB::transaction(function () use ($terminal, $userId, $cash) {
            // Terminal row lock: do tab se ek saath "Open" dabe to bhi ek hi shift
            DB::table('terminal_details')->where('terminal_id', $terminal->terminal_id)->lockForUpdate()->first();
            if ($open = $this->openShift((int) $terminal->terminal_id)) {
                return $open;
            }

            $id = DB::table('sales_opening')->insertGetId([
                'user_id' => $userId,
                'balance' => $cash,
                'status' => 1,
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
                'terminal_id' => (int) $terminal->terminal_id,
            ]);

            return $this->openShift((int) $terminal->terminal_id) ?? (object) ['opening_id' => $id];
        });
    }

    /** Shift ka hisaab (close screen ke liye) — void / cancel ke baghair */
    public function summary(int $openingId): array
    {
        $row = DB::selectOne(
            'SELECT COUNT(*) AS orders,
                    IFNULL(SUM(CAST(total_amount AS DECIMAL(14,2))), 0) AS total,
                    IFNULL(SUM(CASE WHEN status = 4 THEN CAST(total_amount AS DECIMAL(14,2)) ELSE 0 END), 0) AS delivered,
                    IFNULL(SUM(CASE WHEN payment_id = 1 THEN CAST(total_amount AS DECIMAL(14,2)) ELSE 0 END), 0) AS cash
             FROM sales_receipts WHERE opening_id = ? AND status NOT IN (5, 12) AND IFNULL(void_receipt, 0) = 0',
            [$openingId]
        );
        $opening = (float) DB::table('sales_opening')->where('opening_id', $openingId)->value('balance');

        // Customer Credit orders pe liya advance (ledger row: credit = advance, payment_mode_id = advance ki type)
        $advance = DB::selectOne(
            'SELECT IFNULL(SUM(CASE WHEN ca.payment_mode_id = 1 THEN ca.credit ELSE 0 END), 0) AS cash,
                    IFNULL(SUM(CASE WHEN ca.payment_mode_id <> 1 THEN ca.credit ELSE 0 END), 0) AS other
             FROM customer_account ca JOIN sales_receipts r ON r.id = ca.receipt_no
             WHERE r.opening_id = ? AND r.payment_id = 3 AND ca.opening_id = ? AND ca.received = 0 AND ca.credit > 0
               AND r.status NOT IN (5, 12) AND IFNULL(r.void_receipt, 0) = 0',
            [$openingId, $openingId]
        );

        return [
            'orders' => (int) $row->orders,
            'total' => (float) $row->total,
            'delivered' => (float) $row->delivered,
            'cash' => (float) $row->cash,
            'advanceCash' => (float) $advance->cash,
            'advanceOther' => (float) $advance->other,
            'opening' => $opening,
            'expectedCash' => round($opening + (float) $row->cash + (float) $advance->cash, 2),
        ];
    }

    public function close(int $companyId, int $branchId, int $userId, int $openingId, $closingCash): void
    {
        if (!is_numeric($closingCash) || (float) $closingCash < 0) {
            throw new RuntimeException('Please enter the cash in hand to close the shift.');
        }

        $terminal = $this->terminal($companyId, $branchId, $userId);
        if (!$terminal) {
            throw new RuntimeException('No shift is open.');
        }

        DB::transaction(function () use ($terminal, $openingId, $closingCash) {
            $shift = DB::table('sales_opening')->where('opening_id', $openingId)->lockForUpdate()->first();
            if (!$shift || (int) $shift->terminal_id !== (int) $terminal->terminal_id || (int) $shift->status !== 1
                || DB::table('sales_closing')->where('opening_id', $openingId)->exists()) {
                throw new RuntimeException('This shift is already closed. Reload the page.');
            }

            DB::table('sales_closing')->insert([
                'opening_id' => $openingId,
                'balance' => (float) $closingCash,
                'date' => date('Y-m-d'),
                'time' => date('H:i:s'),
            ]);
            DB::table('sales_opening')->where('opening_id', $openingId)->update(['status' => 2]);
        });
    }
}
