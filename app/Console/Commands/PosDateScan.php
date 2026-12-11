<?php

namespace App\Console\Commands;

use App\Services\PosDate\PosDateCheckService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * POS Date Review (PD.3): har minute naye POS bills / shifts dekh kar ghalat machine date ka NOTE (pos_date_flags).
 * Webservice ko nahi chhedte — bill upload ka raasta waisa hi (us me Laravel ka doosra DB connection har bill pe nahi khulta).
 * Pehli dafa: abhi ke aakhri id se shuru (purane bills `pos-date:backfill` se).
 * Ek hi waqt me aaye bills ke id kabhi ulte commit hote hain → har run pichhle OVERLAP id dobara (check dohraata nahi).
 */
class PosDateScan extends Command
{
    protected $signature = 'pos-date:scan {--limit=3000 : Ek run me zyada se zyada bills} {--budget=40 : Ek run me zyada se zyada seconds}';

    protected $description = 'Note newly synced POS bills / shifts whose machine date looks wrong (POS Date Review)';

    private const OVERLAP = 30;

    public function handle(PosDateCheckService $check): int
    {
        if (!PosDateCheckService::ready() || !$this->hasStateTable()) {
            return self::SUCCESS;
        }
        $t0 = microtime(true);
        $budget = max(1, (int) $this->option('budget'));
        $flagged = 0;

        // shifts pehle (kam hoti hain — bills ka bojh inhe na roke)
        $cursor = $this->cursor('opening', fn () => (int) DB::table('sales_opening')->max('opening_id'));
        if ($cursor !== null) {
            $rows = DB::table('sales_opening')->where('opening_id', '>', max(0, $cursor - self::OVERLAP))->orderBy('opening_id')->limit(1000)->pluck('opening_id');
            $last = $cursor;
            foreach ($rows as $id) {
                if (microtime(true) - $t0 > $budget) {
                    break;
                }
                $flagged += $check->checkShift((int) $id) ? 1 : 0;
                $last = max($last, (int) $id);
            }
            $this->save('opening', $last);
        }

        // bills
        $cursor = $this->cursor('receipt', fn () => (int) DB::table('sales_receipts')->max('id'));
        if ($cursor !== null) {
            $rows = DB::table('sales_receipts')->where('id', '>', max(0, $cursor - self::OVERLAP))->where('web', 0)
                ->orderBy('id')->limit((int) $this->option('limit'))->pluck('id');
            $received = $rows->isEmpty() ? collect() : DB::table('orders_logs')->whereIn('order_id', $rows->all())
                ->groupBy('order_id')->selectRaw('order_id, MIN(date) AS d')->pluck('d', 'order_id');
            $last = $cursor;
            foreach ($rows as $id) {
                if (microtime(true) - $t0 > $budget) {
                    break;
                }
                // server pe aane ka waqt (webservice ka orders_logs, Asia/Karachi); na ho to abhi
                $at = isset($received[$id]) ? Carbon::parse($received[$id]) : now();
                $flagged += $check->checkReceipt((int) $id, $at) ? 1 : 0;
                $last = max($last, (int) $id);
            }
            $this->save('receipt', $last);
        }

        if ($flagged) {
            $this->info("{$flagged} flagged");
        }
        return self::SUCCESS;
    }

    /** null = pehli dafa (abhi ke aakhri id se shuru kiya, is run me kuch nahi) */
    private function cursor(string $name, callable $start): ?int
    {
        $v = DB::table('pos_date_scan_state')->where('name', $name)->value('last_id');
        if ($v === null) {
            DB::table('pos_date_scan_state')->insertOrIgnore(['name' => $name, 'last_id' => $start(), 'updated_at' => now()]);
            return null;
        }
        return (int) $v;
    }

    private function save(string $name, int $last): void
    {
        DB::table('pos_date_scan_state')->where('name', $name)->update(['last_id' => $last, 'updated_at' => now()]);
    }

    private function hasStateTable(): bool
    {
        try {
            DB::select('SELECT 1 FROM pos_date_scan_state LIMIT 0');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
