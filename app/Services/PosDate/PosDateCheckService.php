<?php

namespace App\Services\PosDate;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS Date Review (PD.2): sync ke waqt POS bill / shift ki date dekh kar shak ho to `pos_date_flags` me NOTE.
 * Bill / shift ki date kabhi nahi badalta — admin panel (`/pos-date-review`) se approve kar ke badalta hai.
 *
 * Device offline ho to bill banate waqt server se check nahi ho sakta — isliye ye check bill server pe aane ke baad chalta hai:
 * cron `pos-date:scan` har minute naye bills / shifts dekhta hai. Webservice (bill upload) ko nahi chheda — us me har bill pe
 * Laravel ka doosra DB connection khulta (Hostinger ~20 naye connections / s had) aur upload ruk sakta tha.
 *
 * Qaide:
 *  - impossible: date ghalat format, 2019 se pehle, ya kal se aage
 *  - future:     device waqt server ke waqt se 12 ghante+ aage (bill server pe aane ke baad nahi ban sakta)
 *  - backwards:  counter (machine_terminal_count) terminal ke aakhri sahi bill se aage, magar date 1 din+ peeche
 * Nahi pakadta: der se upload (counter bhi purana → date sahi), app reinstall (counter chhota ho jaye, date sahi → yaad naye sire se).
 * Terminal ki yaad (`pos_terminal_clock`) sirf saaf bill se badalti hai; pehli dafa DB se seed (aakhri bill jo usi / agle din server pe aaya).
 */
class PosDateCheckService
{
    public const MIN_DATE = '2019-01-01';
    public const FUTURE_HOURS = 12;
    public const BACK_DAYS = 1;
    /** counter itna chhota ho jaye (aur date sahi ho) to app reinstall maano */
    public const RESET_GAP = 50;

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        // information_schema ki jagah seedhi query (temporary table / migration se pehle bhi sahi jawab)
        return self::$ready ??= (function () {
            try {
                DB::select('SELECT 1 FROM pos_date_flags LIMIT 0');
                DB::select('SELECT 1 FROM pos_terminal_clock LIMIT 0');
                return true;
            } catch (\Throwable) {
                return false;
            }
        })();
    }

    /** tests ke liye (temporary tables ke baad) */
    public static function resetReady(): void
    {
        self::$ready = null;
    }

    /** @return string|null rule jis pe note hua, warna null */
    public function checkReceipt(int $receiptId, ?Carbon $now = null): ?string
    {
        if (!self::ready() || $receiptId <= 0) {
            return null;
        }
        $now ??= now();

        $r = DB::table('sales_receipts as sr')
            ->leftJoin('branch as b', 'b.branch_id', '=', 'sr.branch')
            ->where('sr.id', $receiptId)
            ->select('sr.id', 'sr.terminal_id', 'sr.branch', 'sr.opening_id', 'sr.date', 'sr.time', 'sr.machine_terminal_count', 'sr.web', 'b.company_id')
            ->first();
        if (!$r || (int) $r->web === 1 || !$r->terminal_id || !$r->company_id || $this->isWebTerminal((int) $r->terminal_id)) {
            return null;
        }

        $existing = DB::table('pos_date_flags')->where('type', 'bill')->where('receipt_id', $r->id)->value('rule');
        if ($existing) {
            return $existing;
        }

        $mtc = self::counter($r->machine_terminal_count);
        $device = self::deviceDateTime($r->date, $r->time);
        $state = $this->state((int) $r->terminal_id, (int) $r->id);
        $rule = $this->rule((string) $r->date, $device, $mtc, $state, $now);

        if ($rule) {
            DB::table('pos_date_flags')->insertOrIgnore([
                'type' => 'bill',
                'company_id' => (int) $r->company_id,
                'branch_id' => $r->branch ? (int) $r->branch : null,
                'terminal_id' => (int) $r->terminal_id,
                'receipt_id' => (int) $r->id,
                'opening_id' => $r->opening_id ? (int) $r->opening_id : null,
                'machine_count' => $mtc,
                'device_date' => mb_substr((string) $r->date, 0, 20),
                'device_time' => mb_substr((string) $r->time, 0, 20),
                'received_at' => $now->format('Y-m-d H:i:s'),
                'rule' => $rule,
                'last_good_receipt_id' => $state->last_good_receipt_id ?? null,
                'last_good_at' => $state->last_good_at ?? null,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return $rule;
        }

        $this->remember((int) $r->terminal_id, (int) $r->id, $device, $mtc, $state, $now);
        return null;
    }

    /** Nayi shift (sales_opening) — sirf note; terminal ki yaad nahi badalti. */
    public function checkShift(int $openingId, ?Carbon $now = null): ?string
    {
        if (!self::ready() || $openingId <= 0) {
            return null;
        }
        $now ??= now();

        $s = DB::table('sales_opening as so')
            ->join('terminal_details as td', 'td.terminal_id', '=', 'so.terminal_id')
            ->join('branch as b', 'b.branch_id', '=', 'td.branch_id')
            ->where('so.opening_id', $openingId)
            ->select('so.opening_id', 'so.terminal_id', 'so.date', 'so.time', 'td.branch_id', 'b.company_id')
            ->first();
        if (!$s || !$s->company_id || $this->isWebTerminal((int) $s->terminal_id)) {
            return null;
        }
        if (DB::table('pos_date_flags')->where('type', 'shift')->where('opening_id', $s->opening_id)->exists()) {
            return null;
        }

        $device = self::deviceDateTime($s->date, $s->time);
        $state = $this->state((int) $s->terminal_id, PHP_INT_MAX);
        // shift ka counter nahi hota — peeche wala qaida seedha terminal ki yaad se
        $rule = $this->rule((string) $s->date, $device, null, $state, $now);
        // Sirf tab jab yaad (aakhri sahi bill) is shift se PEHLE wali shift ki ho — warna ye shift nayi nahi
        // (cron overlap me dobara dekhi gayi purani shift, ya isi shift ke baad ke sahi bills) aur ghalat "peeche" lagti.
        if (!$rule && $state && $device && !empty($state->last_good_receipt_id)
            && $device->lt(Carbon::parse($state->last_good_at)->subDays(self::BACK_DAYS))) {
            $goodOpening = (int) DB::table('sales_receipts')->where('id', $state->last_good_receipt_id)->value('opening_id');
            if ($goodOpening > 0 && $goodOpening < (int) $s->opening_id) {
                $rule = 'backwards';
            }
        }
        if (!$rule) {
            return null;
        }

        DB::table('pos_date_flags')->insert([
            'type' => 'shift',
            'company_id' => (int) $s->company_id,
            'branch_id' => (int) $s->branch_id,
            'terminal_id' => (int) $s->terminal_id,
            'receipt_id' => null,
            'opening_id' => (int) $s->opening_id,
            'machine_count' => null,
            'device_date' => mb_substr((string) $s->date, 0, 20),
            'device_time' => mb_substr((string) $s->time, 0, 20),
            'received_at' => $now->format('Y-m-d H:i:s'),
            'rule' => $rule,
            'last_good_receipt_id' => $state->last_good_receipt_id ?? null,
            'last_good_at' => $state->last_good_at ?? null,
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return $rule;
    }

    public function rule(string $date, ?Carbon $device, ?int $mtc, ?object $state, Carbon $now): ?string
    {
        if (!$device || $date < self::MIN_DATE || $date > $now->copy()->addDay()->toDateString()) {
            return 'impossible';
        }
        if ($device->gt($now->copy()->addHours(self::FUTURE_HOURS))) {
            return 'future';
        }
        if ($state && $mtc && $state->last_machine_count && $mtc > (int) $state->last_machine_count
            && $device->lt(Carbon::parse($state->last_good_at)->subDays(self::BACK_DAYS))) {
            return 'backwards';
        }
        return null;
    }

    public static function deviceDateTime($date, $time): ?Carbon
    {
        $date = trim((string) $date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $time = trim((string) $time);
        if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $time)) {
            $time = '00:00:00';
        } elseif (strlen($time) <= 5) {
            $time .= ':00';
        }
        try {
            $dt = Carbon::createFromFormat('Y-m-d H:i:s', $date . ' ' . $time);
            return $dt && $dt->format('Y-m-d') === $date ? $dt : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function counter($value): ?int
    {
        $value = trim((string) $value);
        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Terminal ki yaad; na ho to DB se seed (is bill se pehle ka aakhri bill jo usi / agle din server pe aaya). */
    private function state(int $terminalId, int $beforeReceiptId): ?object
    {
        $state = DB::table('pos_terminal_clock')->where('terminal_id', $terminalId)->first();
        if ($state) {
            return $state;
        }

        $recent = DB::table('sales_receipts')
            ->where('terminal_id', $terminalId)->where('web', 0)->where('id', '<', $beforeReceiptId)
            ->orderByDesc('id')->limit(300)
            ->get(['id', 'date', 'time', 'machine_terminal_count']);
        if ($recent->isEmpty()) {
            return null;
        }
        $synced = DB::table('orders_logs')->whereIn('order_id', $recent->pluck('id')->all())
            ->groupBy('order_id')->selectRaw('order_id, MIN(date) AS d')->pluck('d', 'order_id');

        foreach ($recent as $row) {
            $device = self::deviceDateTime($row->date, $row->time);
            $sync = $synced[$row->id] ?? null;
            if (!$device || !$sync || $row->date < self::MIN_DATE) {
                continue;
            }
            $gap = abs(Carbon::parse(substr((string) $sync, 0, 10))->diffInDays(Carbon::parse($row->date), false));
            if ($gap <= 1) {
                $seed = [
                    'terminal_id' => $terminalId,
                    'last_good_at' => $device->format('Y-m-d H:i:s'),
                    'last_good_receipt_id' => (int) $row->id,
                    'last_machine_count' => self::counter($row->machine_terminal_count),
                    'updated_at' => now(),
                ];
                DB::table('pos_terminal_clock')->insertOrIgnore($seed);
                return DB::table('pos_terminal_clock')->where('terminal_id', $terminalId)->first();
            }
        }
        return null;
    }

    private function remember(int $terminalId, int $receiptId, ?Carbon $device, ?int $mtc, ?object $state, Carbon $now): void
    {
        if (!$device) {
            return;
        }
        $at = $device->format('Y-m-d H:i:s');

        if (!$state) {
            DB::table('pos_terminal_clock')->insertOrIgnore([
                'terminal_id' => $terminalId, 'last_good_at' => $at, 'last_good_receipt_id' => $receiptId,
                'last_machine_count' => $mtc, 'updated_at' => $now,
            ]);
            return;
        }

        $last = $state->last_machine_count ? (int) $state->last_machine_count : null;
        $lastAt = (string) $state->last_good_at;
        $later = max($lastAt, $at);
        $update = null;

        if ($mtc && $last && $mtc > $last) {
            $update = ['last_machine_count' => $mtc, 'last_good_receipt_id' => $receiptId, 'last_good_at' => $later];
        } elseif ($mtc && $last && $mtc < $last - self::RESET_GAP && $device->gte(Carbon::parse($lastAt)->subDays(self::BACK_DAYS))) {
            // app reinstall: counter naye sire se, date sahi
            $update = ['last_machine_count' => $mtc, 'last_good_receipt_id' => $receiptId, 'last_good_at' => $later];
        } elseif ((!$mtc || !$last) && $at > $lastAt) {
            $update = ['last_machine_count' => $mtc ?? $last, 'last_good_receipt_id' => $receiptId, 'last_good_at' => $at];
        }
        // warna: der se aaya purana bill — yaad waisi hi

        if ($update) {
            DB::table('pos_terminal_clock')->where('terminal_id', $terminalId)->update($update + ['updated_at' => $now]);
        }
    }

    private function isWebTerminal(int $terminalId): bool
    {
        static $hasType = null;
        $hasType ??= Schema::hasColumn('terminal_details', 'terminal_type');
        return $hasType && DB::table('terminal_details')->where('terminal_id', $terminalId)->value('terminal_type') === 'web';
    }
}
