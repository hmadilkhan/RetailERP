<?php

namespace App\Services\PosDate;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * POS Date Review (PD.4): `pos_date_flags` ke bills groups me (terminal + shift + machine date), asli din ka mashwara,
 * aur admin ke approve / ignore / undo. Date sirf approve pe badalti hai (ek transaction, flag me purani / nayi date).
 *
 * Mashwara: counter me group se pehle aur baad ka "sahi bill" (jo usi / agle din server pe aaya → us waqt ghadi sahi thi;
 * isi daur ka: group ke server pe aane se 60 din ke andar). Asli waqt in dono ke beech; machine-time aur asli-time ka farq
 * ek daur me ek jaisa maan kar har bill ki range. Upload ka waqt sirf aakhri had (raat ka bill agli subah upload hota hai).
 */
class PosDateReviewService
{
    public const ANCHOR_WINDOW = 150;   // counter me kitna aage / peeche sahi bill dhoondo
    public const ERA_DAYS = 60;         // sahi bill group ke upload se itne din ke andar ho (counter reset / reinstall)
    public const POSTING_LOOKBACK = 45; // accounting:post itne din peeche khud dobara dekhta hai

    /** @return Collection<int, object> pending / approved / ignored bill groups (suggestion ke baghair) */
    public function groups(int $companyId, string $status = 'pending', ?int $branchId = null): Collection
    {
        $rows = DB::table('pos_date_flags as f')
            ->join('sales_receipts as sr', 'sr.id', '=', 'f.receipt_id')
            ->leftJoin('terminal_details as td', 'td.terminal_id', '=', 'f.terminal_id')
            ->leftJoin('branch as b', 'b.branch_id', '=', 'f.branch_id')
            ->leftJoin('sales_opening as so', 'so.opening_id', '=', 'f.opening_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'sr.customer_id')
            ->where('f.company_id', $companyId)->where('f.type', 'bill')->where('f.status', $status)
            ->when($branchId, fn ($q) => $q->where('f.branch_id', $branchId))
            ->orderBy('b.branch_name')->orderBy('f.terminal_id')->orderBy('f.machine_count')->orderBy('f.receipt_id')
            ->select('f.*', 'sr.date as current_date', 'sr.time as current_time', 'sr.receipt_no', 'sr.total_amount', 'sr.status as order_status',
                'sr.void_receipt', 'sr.order_delivery_date as delivered_at', 'td.terminal_name', 'b.branch_name', 'so.date as shift_date', 'so.time as shift_time', 'cu.name as customer')
            ->get();

        $groups = [];
        foreach ($rows as $row) {
            // Livewire wire:model path me chale — sirf harf / number / _
            $key = 'g' . $row->terminal_id . '_' . ($row->opening_id ?: 0) . '_' . preg_replace('/\W/', '', (string) $row->device_date);
            $g = $groups[$key] ??= (object) [
                'key' => $key, 'terminal_id' => (int) $row->terminal_id, 'terminal_name' => $row->terminal_name,
                'branch_id' => (int) $row->branch_id, 'branch_name' => trim((string) $row->branch_name),
                'opening_id' => $row->opening_id ? (int) $row->opening_id : null, 'shift_date' => $row->shift_date, 'shift_time' => $row->shift_time,
                'device_date' => $row->device_date, 'rules' => [], 'bills' => [], 'amount' => 0.0, 'delivered' => 0,
                'received_from' => null, 'received_to' => null, 'action_at' => null, 'new_dates' => [],
            ];
            $g->bills[] = $row;
            $g->amount += (float) $row->total_amount;
            $g->delivered += ((int) $row->order_status === 4 && !(int) $row->void_receipt) ? 1 : 0;
            $g->rules[$row->rule] = true;
            $g->received_from = min($g->received_from ?? '9', (string) $row->received_at);
            $g->received_to = max($g->received_to ?? '', (string) $row->received_at);
            $g->action_at = max($g->action_at ?? '', (string) $row->action_at);
            if ($row->new_date) {
                $g->new_dates[$row->new_date] = true;
            }
        }

        $shiftFlags = $this->shiftFlags($companyId, array_values(array_filter(array_map(fn ($g) => $g->opening_id, $groups))));
        foreach ($groups as $g) {
            $g->rules = array_keys($g->rules);
            $g->new_dates = array_keys($g->new_dates);
            $g->shift_flag = $g->opening_id ? ($shiftFlags[$g->opening_id] ?? null) : null;
            // shift bhi usi ghalat date pe khuli (ya alag se flag hui)
            $g->shift_wrong = $g->opening_id && ($g->shift_date === $g->device_date || ($g->shift_flag && $g->shift_flag->status === 'pending'));
        }

        return collect(array_values($groups))->sortByDesc(fn ($g) => $status === 'pending' ? $g->received_to : $g->action_at)->values();
    }

    /** Shifts jin ka alag se flag hai magar un ke bills flag nahi (shift ghalat date pe khuli, bills sahi). */
    public function shiftOnly(int $companyId, string $status = 'pending', ?int $branchId = null): Collection
    {
        $billShifts = DB::table('pos_date_flags')->where('company_id', $companyId)->where('type', 'bill')->where('status', $status)
            ->whereNotNull('opening_id')->distinct()->pluck('opening_id')->all();

        $rows = DB::table('pos_date_flags as f')
            ->join('sales_opening as so', 'so.opening_id', '=', 'f.opening_id')
            ->leftJoin('terminal_details as td', 'td.terminal_id', '=', 'f.terminal_id')
            ->leftJoin('branch as b', 'b.branch_id', '=', 'f.branch_id')
            ->where('f.company_id', $companyId)->where('f.type', 'shift')->where('f.status', $status)
            ->when($branchId, fn ($q) => $q->where('f.branch_id', $branchId))
            ->when($billShifts, fn ($q) => $q->whereNotIn('f.opening_id', $billShifts))
            ->orderByDesc('f.id')
            ->select('f.*', 'so.date as current_date', 'so.time as current_time', 'td.terminal_name', 'b.branch_name')
            ->get();

        $ids = $rows->pluck('opening_id')->all();
        $bills = $ids ? DB::table('sales_receipts')->whereIn('opening_id', $ids)
            ->where('date', '>=', PosDateCheckService::MIN_DATE)->where('date', 'like', '____-__-__')
            ->groupBy('opening_id')->selectRaw('opening_id, MIN(date) AS first_bill, MAX(date) AS last_bill, COUNT(*) AS n')
            ->get()->keyBy('opening_id') : collect();
        $closing = $ids ? DB::table('sales_closing')->whereIn('opening_id', $ids)->pluck('date', 'opening_id') : collect();

        foreach ($rows as $r) {
            $b = $bills[$r->opening_id] ?? null;
            $r->first_bill = $b->first_bill ?? null;
            $r->last_bill = $b->last_bill ?? null;
            $r->bill_count = (int) ($b->n ?? 0);
            $r->closed_on = $closing[$r->opening_id] ?? null;
            // shift pehle bill ke din (ya us se pehle) khuli; bill na ho to band hone ka din
            $r->suggested = $r->first_bill ?: $r->closed_on;
        }
        return $rows;
    }

    /** Group ka mashwara: pichhla / agla sahi bill, har bill ki range + andaza, aur yaqeen. */
    public function suggest(object $group): object
    {
        $bills = $group->bills;
        $counts = array_values(array_filter(array_map(fn ($b) => $b->machine_count ? (int) $b->machine_count : null, $bills)));
        $received = Carbon::parse($group->received_from);
        $out = (object) ['prev' => null, 'next' => null, 'bills' => [], 'date' => null, 'certainty' => 'Confirm karo', 'mixed' => false];

        if ($counts) {
            $min = min($counts);
            $max = max($counts);
            $flagged = DB::table('pos_date_flags')->where('terminal_id', $group->terminal_id)->where('type', 'bill')
                ->whereBetween('machine_count', [max(1, $min - self::ANCHOR_WINDOW), $max + self::ANCHOR_WINDOW])->pluck('receipt_id')->flip();
            $cand = DB::table('sales_receipts')->where('terminal_id', $group->terminal_id)->where('web', 0)
                ->whereRaw('CAST(machine_terminal_count AS UNSIGNED) BETWEEN ? AND ?', [max(1, $min - self::ANCHOR_WINDOW), $max + self::ANCHOR_WINDOW])
                ->whereBetween('date', [$received->copy()->subDays(self::ERA_DAYS)->toDateString(), $received->copy()->addDay()->toDateString()])
                ->get(['id', 'date', 'time', 'machine_terminal_count']);
            $synced = $cand->isEmpty() ? collect() : DB::table('orders_logs')->whereIn('order_id', $cand->pluck('id')->all())
                ->groupBy('order_id')->selectRaw('order_id, MIN(date) AS d')->pluck('d', 'order_id');

            foreach ($cand as $c) {
                if (isset($flagged[$c->id]) || !isset($synced[$c->id])) {
                    continue;
                }
                $dt = PosDateCheckService::deviceDateTime($c->date, $c->time);
                if (!$dt || abs(Carbon::parse(substr((string) $synced[$c->id], 0, 10))->diffInDays(Carbon::parse($c->date), false)) > 1) {
                    continue; // sahi bill nahi (der se aaya — us din ghadi ka saboot nahi)
                }
                $m = (int) $c->machine_terminal_count;
                $anchor = (object) ['id' => (int) $c->id, 'count' => $m, 'at' => $dt];
                if ($m < $min && (!$out->prev || $m > $out->prev->count)) {
                    $out->prev = $anchor;
                }
                if ($m > $max && (!$out->next || $m < $out->next->count)) {
                    $out->next = $anchor;
                }
            }
        }

        // har bill: machine-time − farq = asli; farq ki had: pehle sahi bill ke baad, agle sahi bill / upload / deliver se pehle
        $items = [];
        foreach ($bills as $b) {
            $delivered = $this->deliveredAt($b->delivered_at ?? null, $out->prev?->at);
            $cap = $this->minTime($out->next?->at, $b->received_at ? Carbon::parse($b->received_at) : null);
            $items[] = (object) ['id' => (int) $b->receipt_id, 'dt' => PosDateCheckService::deviceDateTime($b->device_date, $b->device_time),
                'cap' => $this->minTime($cap, $delivered), 'delivered' => $delivered,
                'delivered_used' => $delivered && (!$cap || $delivered->lt($cap)),
                'delivered_bad' => !empty($b->delivered_at) && !$delivered];
        }
        $usable = array_filter($items, fn ($i) => $i->dt);
        $monotonic = true;
        $prevDt = null;
        foreach ($usable as $i) {
            if ($prevDt && $i->dt->lt($prevDt)) {
                $monotonic = false;
            }
            $prevDt = $i->dt;
        }

        $hi = null;
        $lo = null;
        if ($out->prev && $usable && $monotonic && count($usable) === count($items)) {
            $hi = min(array_map(fn ($i) => $i->dt->getTimestamp(), $usable)) - $out->prev->at->getTimestamp();
            $caps = array_filter(array_map(fn ($i) => $i->cap ? $i->dt->getTimestamp() - $i->cap->getTimestamp() : null, $usable), fn ($v) => $v !== null);
            $lo = $caps ? max($caps) : null;

            // Poori ghalat daur (isi machine ke pichhle / agle ghalat bills, doosre cards bhi) — ghadi ek hi farq se chali
            // to us daur ka pehla bill farq ki upar ki had aur har bill ki cap neeche ki had tang karta hai.
            $seg = $counts ? $this->runSegment((int) $group->terminal_id, $out, min($counts), max($counts)) : null;
            if ($seg) {
                $hi2 = min($hi, $seg['first'] - $out->prev->at->getTimestamp());
                $lo2 = $seg['lo'] !== null ? max($lo ?? PHP_INT_MIN, $seg['lo']) : $lo;
                if ($lo2 === null || $lo2 <= $hi2) {
                    [$hi, $lo] = [$hi2, $lo2];
                }
            }
        }

        $days = [];
        $allSure = true;
        $allNear = true;
        foreach ($items as $i) {
            if ($hi !== null && $lo !== null && $lo <= $hi) {
                $from = Carbon::createFromTimestamp($i->dt->getTimestamp() - $hi, $i->dt->getTimezone());
                $to = Carbon::createFromTimestamp($i->dt->getTimestamp() - $lo, $i->dt->getTimezone());
                $est = Carbon::createFromTimestamp($i->dt->getTimestamp() - intdiv($lo + $hi, 2), $i->dt->getTimezone());
            } else {
                $from = $out->prev?->at;
                $to = $i->cap;
                $est = null;
            }
            $sure = $from && $to && $from->toDateString() === $to->toDateString();
            $near = $from && $to && $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) <= 2 && ($sure || $est);
            $day = $sure ? $from->toDateString() : $est?->toDateString();
            $out->bills[$i->id] = (object) ['from' => $from, 'to' => $to, 'date' => $day, 'time' => $est && ($sure || $near) ? $est->format('H:i') : null,
                'certainty' => $sure ? 'Pakka' : ($near ? 'Andaza' : 'Confirm karo'),
                'delivered_used' => $i->delivered_used, 'delivered_bad' => $i->delivered_bad];
            $allSure = $allSure && $sure;
            $allNear = $allNear && $near;
            if ($day) {
                $days[$day] = ($days[$day] ?? 0) + 1;
            }
        }

        if ($days) {
            arsort($days);
            $out->date = array_key_first($days);
            $out->mixed = count($days) > 1;
        }
        $out->certainty = $allSure ? 'Pakka' : ($allNear ? 'Andaza' : 'Confirm karo');
        return $out;
    }

    /**
     * Approve: bills ki date badlo. $dates = [receipt_id => 'Y-m-d'] (group me har bill ki date; sab ki ek bhi ho sakti hai).
     * @return array{bills:int, shift:bool, accounting_dates:array<int,string>}
     */
    public function approve(int $companyId, array $dates, bool $fixShift, int $userId): array
    {
        $today = now()->toDateString();
        foreach ($dates as $id => $date) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || !strtotime($date) || $date < PosDateCheckService::MIN_DATE || $date > $today) {
                throw new InvalidArgumentException("Date for bill #{$id} must be between " . PosDateCheckService::MIN_DATE . " and today.");
            }
        }

        $flags = DB::table('pos_date_flags')->where('company_id', $companyId)->where('type', 'bill')->where('status', 'pending')
            ->whereIn('receipt_id', array_map('intval', array_keys($dates)))->get();
        if ($flags->isEmpty()) {
            return ['bills' => 0, 'shift' => false, 'accounting_dates' => []];
        }

        $touched = [];
        $shiftDone = false;
        DB::transaction(function () use ($flags, $dates, $fixShift, $userId, $companyId, &$touched, &$shiftDone) {
            $now = now();
            $qb = Schema::hasColumn('sales_receipts', 'needs_qb_update') && Schema::hasColumn('sales_receipts', 'qb_invoice_id');
            $shiftNew = [];
            foreach ($flags as $f) {
                $new = $dates[$f->receipt_id];
                $receipt = DB::table('sales_receipts')->where('id', $f->receipt_id)->lockForUpdate()->first(['id', 'date', 'opening_id']);
                if (!$receipt) {
                    continue;
                }
                DB::table('sales_receipts')->where('id', $f->receipt_id)->update(['date' => $new]);
                if ($qb) {
                    DB::table('sales_receipts')->where('id', $f->receipt_id)->whereNotNull('qb_invoice_id')->update(['needs_qb_update' => 1]);
                }
                DB::table('pos_date_flags')->where('id', $f->id)->update([
                    'status' => 'approved', 'old_date' => $receipt->date, 'new_date' => $new,
                    'action_by' => $userId, 'action_at' => $now, 'updated_at' => $now,
                ]);
                $touched[] = (string) $receipt->date;
                $touched[] = $new;
                if ($receipt->opening_id) {
                    $shiftNew[$receipt->opening_id] = min($shiftNew[$receipt->opening_id] ?? '9999-12-31', $new);
                }
            }

            if ($fixShift) {
                foreach ($shiftNew as $openingId => $new) {
                    $shift = DB::table('sales_opening')->where('opening_id', $openingId)->lockForUpdate()->first(['opening_id', 'date', 'terminal_id']);
                    if (!$shift || $shift->date === $new) {
                        continue;
                    }
                    // shift ka din: is ke sahi bills ka pehla din is se pehle ho to wo (abhi bhi ghalat / pending bills nahi gine)
                    $stillWrong = DB::table('pos_date_flags')->where('type', 'bill')->where('opening_id', $openingId)
                        ->where('status', 'pending')->pluck('receipt_id')->all();
                    $firstGood = DB::table('sales_receipts')->where('opening_id', $openingId)
                        ->when($stillWrong, fn ($q) => $q->whereNotIn('id', $stillWrong))
                        ->where('date', '>=', PosDateCheckService::MIN_DATE)->where('date', '<=', now()->toDateString())->where('date', 'like', '____-__-__')
                        ->min('date');
                    $new = $firstGood && $firstGood < $new ? $firstGood : $new;
                    DB::table('sales_opening')->where('opening_id', $openingId)->update(['date' => $new]);
                    $row = ['status' => 'approved', 'old_date' => $shift->date, 'new_date' => $new, 'action_by' => $userId, 'action_at' => $now, 'updated_at' => $now];
                    $flag = DB::table('pos_date_flags')->where('type', 'shift')->where('opening_id', $openingId)->first();
                    if ($flag) {
                        DB::table('pos_date_flags')->where('id', $flag->id)->update($row);
                    } else {
                        $branchId = DB::table('terminal_details')->where('terminal_id', $shift->terminal_id)->value('branch_id');
                        DB::table('pos_date_flags')->insert($row + [
                            'type' => 'shift', 'company_id' => $companyId, 'branch_id' => $branchId, 'terminal_id' => (int) $shift->terminal_id,
                            'opening_id' => $openingId, 'device_date' => mb_substr((string) $shift->date, 0, 20), 'rule' => 'with_bills',
                            'received_at' => $now, 'created_at' => $now,
                        ]);
                    }
                    $shiftDone = true;
                }
            }
        });

        return ['bills' => $flags->count(), 'shift' => $shiftDone, 'accounting_dates' => $this->accountingDates($companyId, $touched)];
    }

    /** Akeli shift (bills sahi) ki date approve. */
    public function approveShift(int $companyId, int $flagId, string $date, int $userId): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < PosDateCheckService::MIN_DATE || $date > now()->toDateString()) {
            throw new InvalidArgumentException('Shift date must be between ' . PosDateCheckService::MIN_DATE . ' and today.');
        }
        return DB::transaction(function () use ($companyId, $flagId, $date, $userId) {
            $flag = DB::table('pos_date_flags')->where('id', $flagId)->where('company_id', $companyId)->where('type', 'shift')->where('status', 'pending')->lockForUpdate()->first();
            $shift = $flag ? DB::table('sales_opening')->where('opening_id', $flag->opening_id)->lockForUpdate()->first(['date']) : null;
            if (!$shift) {
                return false;
            }
            DB::table('sales_opening')->where('opening_id', $flag->opening_id)->update(['date' => $date]);
            DB::table('pos_date_flags')->where('id', $flagId)->update([
                'status' => 'approved', 'old_date' => $shift->date, 'new_date' => $date, 'action_by' => $userId, 'action_at' => now(), 'updated_at' => now(),
            ]);
            return true;
        });
    }

    /** "Date sahi hai" — flag band, bill / shift ko haath nahi. */
    public function ignore(int $companyId, array $flagIds, int $userId): int
    {
        return DB::table('pos_date_flags')->where('company_id', $companyId)->where('status', 'pending')->whereIn('id', $flagIds)
            ->update(['status' => 'ignored', 'action_by' => $userId, 'action_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Undo: approved → purani date wapas (sirf jahan abhi bhi nayi date hai — beech me kisi ne aur badla ho to nahi chhedte),
     * ignored → pending. Shifts bhi jo isi group ke saath approve hui.
     * @return int kitne flags wapas pending
     */
    public function undo(int $companyId, array $flagIds, int $userId): int
    {
        $flags = DB::table('pos_date_flags')->where('company_id', $companyId)->whereIn('status', ['approved', 'ignored'])->whereIn('id', $flagIds)->get();
        $n = 0;
        DB::transaction(function () use ($flags, $userId, $companyId, &$n) {
            $now = now();
            $openings = [];
            foreach ($flags as $f) {
                if ($f->status === 'approved') {
                    if ($f->type === 'bill') {
                        DB::table('sales_receipts')->where('id', $f->receipt_id)->where('date', $f->new_date)->update(['date' => $f->old_date]);
                        if ($f->opening_id) {
                            $openings[$f->opening_id] = true;
                        }
                    } else {
                        DB::table('sales_opening')->where('opening_id', $f->opening_id)->where('date', $f->new_date)->update(['date' => $f->old_date]);
                    }
                }
                $n += DB::table('pos_date_flags')->where('id', $f->id)->update([
                    'status' => 'pending', 'old_date' => null, 'new_date' => null, 'action_by' => $userId, 'action_at' => $now, 'updated_at' => $now,
                ]);
            }
            // bills ke saath theek hui shifts bhi wapas
            foreach (array_keys($openings) as $openingId) {
                $s = DB::table('pos_date_flags')->where('company_id', $companyId)->where('type', 'shift')->where('opening_id', $openingId)->where('status', 'approved')->first();
                if (!$s) {
                    continue;
                }
                DB::table('sales_opening')->where('opening_id', $openingId)->where('date', $s->new_date)->update(['date' => $s->old_date]);
                if ($s->rule === 'with_bills') {
                    DB::table('pos_date_flags')->where('id', $s->id)->delete(); // sirf purani date yaad rakhne ke liye bani thi
                } else {
                    DB::table('pos_date_flags')->where('id', $s->id)->update(['status' => 'pending', 'old_date' => null, 'new_date' => null, 'action_by' => $userId, 'action_at' => $now, 'updated_at' => $now]);
                }
            }
        });
        return $n;
    }

    public function pendingCount(int $companyId): int
    {
        if (!PosDateCheckService::ready()) {
            return 0;
        }
        return DB::table('pos_date_flags')->where('company_id', $companyId)->where('status', 'pending')->where('type', 'bill')->count();
    }

    /** Accounting on ho to wo dates jo accounting:post khud nahi dekhega (45 din se purani, posting start ke baad). */
    private function accountingDates(int $companyId, array $dates): array
    {
        if (!Schema::hasTable('accounting_settings')) {
            return [];
        }
        $s = DB::table('accounting_settings')->where('company_id', $companyId)->first();
        if (!$s || !($s->enabled ?? false) || empty($s->posting_start_date)) {
            return [];
        }
        $start = substr((string) $s->posting_start_date, 0, 10);
        $auto = now()->subDays(self::POSTING_LOOKBACK)->toDateString();
        $out = array_values(array_unique(array_filter($dates, fn ($d) => $d >= $start && $d < $auto)));
        sort($out);
        return $out;
    }

    private function shiftFlags(int $companyId, array $openingIds): array
    {
        if (!$openingIds) {
            return [];
        }
        return DB::table('pos_date_flags')->where('company_id', $companyId)->where('type', 'shift')->whereIn('opening_id', $openingIds)
            ->get()->keyBy('opening_id')->all();
    }

    /**
     * Group jis ghalat daur me hai: pichhle sahi bill ke baad se agle sahi bill se pehle tak isi machine ke saare noted bills
     * (counter tarteeb), machine ka waqt jahan peeche gaya (ghadi dobara reset) wahan tukde. Wo tukda jis me poora group hai:
     * ['first' => pehle bill ka machine timestamp, 'lo' => max(machine − cap)] — warna null.
     */
    private function runSegment(int $terminalId, object $out, int $min, int $max): ?array
    {
        if (!$out->prev) {
            return null;
        }
        $upper = $out->next ? $out->next->count - 1 : $max + self::ANCHOR_WINDOW;
        $rows = DB::table('pos_date_flags')->where('terminal_id', $terminalId)->where('type', 'bill')
            ->whereBetween('machine_count', [$out->prev->count + 1, $upper])
            ->orderBy('machine_count')->orderBy('receipt_id')
            ->get(['machine_count', 'device_date', 'device_time', 'received_at']);

        $segments = [];
        $cur = [];
        $last = null;
        foreach ($rows as $r) {
            $dt = PosDateCheckService::deviceDateTime($r->device_date, $r->device_time);
            if (!$dt || ($last && $dt->lt($last))) {
                $cur && $segments[] = $cur;
                $cur = [];
            }
            if ($dt) {
                $cap = $this->minTime($out->next?->at, $r->received_at ? Carbon::parse($r->received_at) : null);
                $cur[] = ['count' => (int) $r->machine_count, 'ts' => $dt->getTimestamp(), 'cap' => $cap?->getTimestamp()];
            }
            $last = $dt;
        }
        $cur && $segments[] = $cur;

        foreach ($segments as $seg) {
            $counts = array_column($seg, 'count');
            if (min($counts) <= $min && max($counts) >= $max) {
                $los = array_filter(array_map(fn ($x) => $x['cap'] !== null ? $x['ts'] - $x['cap'] : null, $seg), fn ($v) => $v !== null);
                return ['first' => $seg[0]['ts'], 'lo' => $los ? max($los) : null];
            }
        }
        return null;
    }

    /**
     * Deliver hone ka waqt (order_delivery_date) — ye bhi POS machine ki ghadi se aata hai (deliver karne wali machine).
     * Sirf tab had ke taur pe lo jab mumkin ho: 2019 ke baad, abhi se aage nahi, pichhle sahi bill ke baad.
     * Warna null (deliver wali machine ki ghadi bhi ghalat thi).
     */
    private function deliveredAt(?string $value, ?Carbon $after): ?Carbon
    {
        if (!$value || !preg_match('/^\d{4}-\d{2}-\d{2}/', $value) || str_starts_with($value, '0000')) {
            return null;
        }
        try {
            $d = Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
        if ($d->toDateString() < PosDateCheckService::MIN_DATE || $d->gt(now()->addHours(PosDateCheckService::FUTURE_HOURS))
            || ($after && $d->lt($after))) {
            return null;
        }
        return $d;
    }

    private function minTime(?Carbon $a, ?Carbon $b): ?Carbon
    {
        if (!$a) {
            return $b;
        }
        if (!$b) {
            return $a;
        }
        return $a->lt($b) ? $a : $b;
    }
}
