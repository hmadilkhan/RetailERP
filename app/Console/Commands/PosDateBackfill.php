<?php

namespace App\Console\Commands;

use App\Services\PosDate\PosDateCheckService;
use App\Services\PosDate\PosDateHistoryScanner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * POS Date Review (PD.5): purane POS bills jin ki date machine ki ghalat ghadi se aayi → `pos_date_flags` (pending) +
 * har terminal ki yaad (`pos_terminal_clock`). Bill / shift ki date nahi badalta — admin panel se approve.
 * Dobara chalane pe pehle se maujood flags nahi dohraata.
 */
class PosDateBackfill extends Command
{
    protected $signature = 'pos-date:backfill
        {--company=* : Company id(s)}
        {--dry-run : Sirf ginti dikhao, kuch mat likho}';

    protected $description = 'Find POS bills / shifts with a wrong machine date and add them to POS Date Review (does not change any date)';

    public function handle(PosDateHistoryScanner $scanner): int
    {
        if (!PosDateCheckService::ready()) {
            $this->error('Tables pos_date_flags / pos_terminal_clock not found — run the migration first.');
            return self::FAILURE;
        }
        $companies = array_map('intval', (array) $this->option('company'));
        if (!$companies) {
            $this->error('Give --company=<id>.');
            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');

        foreach ($companies as $companyId) {
            $t0 = microtime(true);
            $res = $scanner->scan($companyId);
            $shifts = $scanner->impossibleShifts($companyId);
            $byRule = array_count_values(array_column($res['bills'], 'rule'));
            $this->info(sprintf('Company %d: %d bills scanned, %d wrong (%s), %d shifts with impossible date, %d terminals seeded, %.1f s',
                $companyId, $res['scanned'], count($res['bills']), json_encode($byRule), count($shifts), count($res['seeds']), microtime(true) - $t0));
            if ($dry) {
                continue;
            }

            $now = now();
            $added = 0;
            foreach (array_chunk($res['bills'], 200) as $chunk) {
                $added += DB::table('pos_date_flags')->insertOrIgnore(array_map(fn ($b) => $b + [
                    'type' => 'bill', 'company_id' => $companyId, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            $known = DB::table('pos_date_flags')->where('type', 'shift')->whereIn('opening_id', array_column($shifts, 'opening_id') ?: [0])->pluck('opening_id')->flip();
            $shiftRows = [];
            foreach ($shifts as $s) {
                if (isset($known[$s['opening_id']])) {
                    continue;
                }
                $shiftRows[] = [
                    'type' => 'shift', 'company_id' => $companyId, 'branch_id' => $s['branch_id'], 'terminal_id' => $s['terminal_id'],
                    'opening_id' => $s['opening_id'], 'device_date' => mb_substr((string) $s['date'], 0, 20), 'device_time' => mb_substr((string) $s['time'], 0, 20),
                    'rule' => 'impossible', 'status' => 'pending', 'received_at' => null, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            foreach (array_chunk($shiftRows, 200) as $chunk) {
                DB::table('pos_date_flags')->insert($chunk);
            }

            $seeded = 0;
            foreach ($res['seeds'] as $seed) {
                // live sync ne pehle se yaad bana di ho to wo zyada taaza hai — sirf na ho to
                $seeded += DB::table('pos_terminal_clock')->insertOrIgnore($seed + ['updated_at' => $now]);
            }
            $this->info("  added {$added} bill flags, " . count($shiftRows) . " shift flags, {$seeded} terminal clocks");
        }
        return self::SUCCESS;
    }
}
