<?php

namespace App\Services\PosDate;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS Date Review (PD.5): purane bills me machine ki ghalat ghadi dhoondhna (2026-12-11 Snowhite wala tareeqa) — sirf parhta hai.
 *  - "sahi bill" = jo usi / agle din server pe aaya (orders_logs) → us din ghadi sahi thi
 *  - ghalat = naamumkin date (< 2019 / kal se aage) ya counter me pichhle / agle sahi bill se 1 din+ bahar, ya server pe aane ke baad ki date
 *  - sahi bill isi daur ka ho: bill ke upload se 60 din ke andar (counter reset / reinstall); upload log na ho to id ke 20,000 ke andar
 * Der se upload hue purane bills (date sahi) nahi pakde jate.
 */
class PosDateHistoryScanner
{
    public const WINDOW = 150;

    /**
     * @return array{bills: array<int, array>, seeds: array<int, array>, scanned: int}
     *   bills: har ghalat bill (receipt_id, terminal, branch, opening, count, date, time, received_at, rule)
     *   seeds: har terminal ka aakhri sahi bill (pos_terminal_clock ke liye)
     */
    public function scan(int $companyId, ?string $today = null): array
    {
        $today ??= now()->toDateString();
        $tomorrow = Carbon::parse($today)->addDay()->toDateString();
        $days = fn ($a, $b) => (strtotime($a) - strtotime($b)) / 86400;
        // Order Punch ke web terminals nahi (un ki date server banata hai)
        $hasType = Schema::hasColumn('terminal_details', 'terminal_type');
        $terminals = DB::table('terminal_details as td')->join('branch as b', 'b.branch_id', '=', 'td.branch_id')
            ->where('b.company_id', $companyId)
            ->when($hasType, fn ($q) => $q->where(fn ($w) => $w->whereNull('td.terminal_type')->orWhere('td.terminal_type', '!=', 'web')))
            ->pluck('td.terminal_id')->all();

        $bad = [];
        $seeds = [];
        $scanned = 0;
        foreach ($terminals as $terminalId) {
            $rows = DB::select("SET STATEMENT max_statement_time = 60 FOR
                SELECT sr.id, sr.branch, sr.opening_id, sr.date, sr.time, sr.machine_terminal_count AS mtc,
                       (SELECT MIN(ol.date) FROM orders_logs ol WHERE ol.order_id = sr.id) AS synced
                FROM sales_receipts sr WHERE sr.terminal_id = ? AND sr.web = 0 ORDER BY sr.id", [$terminalId]);
            $scanned += count($rows);

            $verified = [];
            foreach ($rows as $r) {
                $r->count = PosDateCheckService::counter($r->mtc);
                $r->sync_date = $r->synced ? substr((string) $r->synced, 0, 10) : null;
                $r->hard = !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->date) || $r->date < PosDateCheckService::MIN_DATE || $r->date > $tomorrow;
                $r->verified = !$r->hard && $r->sync_date && abs($days($r->sync_date, $r->date)) <= 1;
                if ($r->verified && $r->count) {
                    $verified[$r->count][] = $r;
                }
            }
            $pick = function (int $m, object $r) use (&$verified, $days) {
                if (empty($verified[$m])) {
                    return null;
                }
                $c = array_values(array_filter($verified[$m], fn ($a) => $r->sync_date
                    ? ($days($r->sync_date, $a->date) >= -1 && $days($r->sync_date, $a->date) <= PosDateReviewService::ERA_DAYS)
                    : abs($a->id - $r->id) <= 20000));
                if (!$c) {
                    return null;
                }
                usort($c, fn ($a, $b) => abs($a->id - $r->id) <=> abs($b->id - $r->id));
                return $c[0];
            };

            $lastGood = null;
            foreach ($rows as $r) {
                $prev = $next = null;
                if (!$r->verified && $r->count) {
                    for ($k = 1; $k <= self::WINDOW && !$prev; $k++) {
                        $prev = $pick($r->count - $k, $r);
                    }
                    for ($k = 1; $k <= self::WINDOW && !$next; $k++) {
                        $next = $pick($r->count + $k, $r);
                    }
                }
                $counterBad = ($prev && $days($prev->date, $r->date) > 1) || ($next && $days($r->date, $next->date) > 1);
                $afterUpload = !$r->hard && $r->sync_date && $days($r->date, $r->sync_date) > 1;
                if ($r->hard || $counterBad || $afterUpload) {
                    $bad[] = [
                        'receipt_id' => (int) $r->id, 'terminal_id' => (int) $terminalId, 'branch_id' => $r->branch ? (int) $r->branch : null,
                        'opening_id' => $r->opening_id ? (int) $r->opening_id : null, 'machine_count' => $r->count,
                        'device_date' => mb_substr((string) $r->date, 0, 20), 'device_time' => mb_substr((string) $r->time, 0, 20),
                        'received_at' => $r->synced, 'rule' => $r->hard ? 'impossible' : 'history',
                        'last_good_receipt_id' => $prev->id ?? null,
                        'last_good_at' => $prev ? PosDateCheckService::deviceDateTime($prev->date, $prev->time)?->format('Y-m-d H:i:s') : null,
                    ];
                } elseif ($r->verified) {
                    $lastGood = $r;
                }
            }

            if ($lastGood && ($at = PosDateCheckService::deviceDateTime($lastGood->date, $lastGood->time))) {
                $seeds[] = ['terminal_id' => (int) $terminalId, 'last_good_at' => $at->format('Y-m-d H:i:s'),
                    'last_good_receipt_id' => (int) $lastGood->id, 'last_machine_count' => $lastGood->count];
            }
        }

        return ['bills' => $bad, 'seeds' => $seeds, 'scanned' => $scanned];
    }

    /** Shifts jin ki date naamumkin hai (2010 / 2027 …) — bills sahi hon tab bhi. */
    public function impossibleShifts(int $companyId, ?string $today = null): array
    {
        $tomorrow = Carbon::parse($today ?? now()->toDateString())->addDay()->toDateString();
        return DB::table('sales_opening as so')
            ->join('terminal_details as td', 'td.terminal_id', '=', 'so.terminal_id')
            ->join('branch as b', 'b.branch_id', '=', 'td.branch_id')
            ->where('b.company_id', $companyId)
            ->where(fn ($q) => $q->where('so.date', '<', PosDateCheckService::MIN_DATE)->orWhere('so.date', '>', $tomorrow)
                ->orWhere('so.date', 'not like', '____-__-__'))
            ->get(['so.opening_id', 'so.terminal_id', 'so.date', 'so.time', 'td.branch_id'])
            ->map(fn ($s) => (array) $s)->all();
    }
}
