<?php

namespace App\Services\Website;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Website item timing (`website_product_schedules`): product / deal website pe sirf apne
 * waqton me dikhe, baaqi waqt bilkul ghayab.
 *
 * Website (Sabify API) sirf website_products.status 1 padhti hai. Waqt ke bahar is
 * product ki status 1 rows → 4 (SCHEDULE_OFF), waqt shuru → 4 → 1. Haath se chhupa (3)
 * aur unlink (0) cron nahi chhedta. Schedule hata do to bachi 4 rows → 1.
 *
 * Do mode: sab rows day NULL = roz wahi waqt; din wale (1 Mon … 7 Sun) = sirf un dinon,
 * jis din ki row nahi us din poora din chhupa. end <= start = aadhi raat ke paar
 * (20:00–02:00 Fri = Fri 20:00 se Sat 02:00 tak). Waqt app timezone (Asia/Karachi) me.
 */
class ProductScheduleService
{
    public const TABLE = 'website_product_schedules';
    public const SCHEDULE_OFF = 4;
    public const MAX_SLOTS = 50;
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** Migration se pehle code na toote; tests temporary table ke liye true set karte hain */
    public static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable(self::TABLE);
    }

    /**
     * @param  int[]|null  $productIds  null = sab scheduled products
     * @return array<int, list<array{day: ?int, start: string, end: string}>>
     */
    public function slots(?array $productIds = null): array
    {
        if (!self::ready() || ($productIds !== null && empty($productIds))) {
            return [];
        }

        $rows = DB::table(self::TABLE)
            ->when($productIds !== null, fn ($q) => $q->whereIn('inventory_id', $productIds))
            ->orderBy('day')->orderBy('start_time')->orderBy('id')
            ->get(['inventory_id', 'day', 'start_time', 'end_time']);

        $slots = [];
        foreach ($rows as $row) {
            $slots[(int) $row->inventory_id][] = [
                'day'   => $row->day === null ? null : (int) $row->day,
                'start' => substr((string) $row->start_time, 0, 5),
                'end'   => substr((string) $row->end_time, 0, 5),
            ];
        }

        return $slots;
    }

    /** @param list<array{day: ?int, start: string, end: string}> $slots */
    public function isVisibleAt(array $slots, Carbon $at): bool
    {
        if (empty($slots)) {
            return true; // timing nahi = hamesha
        }

        $byDay = !empty(array_filter($slots, fn ($s) => $s['day'] !== null));
        $forDay = fn (int $isoDay) => array_filter($slots, fn ($s) => $s['day'] === ($byDay ? $isoDay : null));
        $time = $at->format('H:i');

        foreach ($forDay($at->isoWeekday()) as $s) {
            if ($s['end'] > $s['start'] ? ($time >= $s['start'] && $time < $s['end']) : $time >= $s['start']) {
                return true;
            }
        }
        // kal ka aadhi raat ke paar wala slot
        foreach ($forDay($at->copy()->subDay()->isoWeekday()) as $s) {
            if ($s['end'] <= $s['start'] && $time < $s['end']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Website rows ko timing ke mutabiq karo: waqt ke andar 4 → 1, bahar 1 → 4.
     *
     * @param  int[]|null  $productIds  null = sab (cron)
     * @return array{shown: int, hidden: int}
     */
    public function sync(?array $productIds = null, ?Carbon $at = null): array
    {
        if (!self::ready()) {
            return ['shown' => 0, 'hidden' => 0];
        }

        $at ??= now();
        $on = [];
        $off = [];
        foreach ($this->slots($productIds) as $productId => $slots) {
            if ($this->isVisibleAt($slots, $at)) {
                $on[] = $productId;
            } else {
                $off[] = $productId;
            }
        }

        $now = date('Y-m-d H:i:s');
        $rows = fn () => DB::table('website_products');
        $hidden = 0;
        $shown = 0;

        foreach (array_chunk($off, 1000) as $ids) {
            $hidden += $rows()->whereIn('inventory_id', $ids)->where('status', 1)
                ->update(['status' => self::SCHEDULE_OFF, 'updated_at' => $now]);
        }
        foreach (array_chunk($on, 1000) as $ids) {
            $shown += $rows()->whereIn('inventory_id', $ids)->where('status', self::SCHEDULE_OFF)
                ->update(['status' => 1, 'updated_at' => $now]);
        }

        // timing hata di gayi — bachi chhupi rows wapas
        $shown += $rows()->where('status', self::SCHEDULE_OFF)
            ->when($productIds !== null, fn ($q) => $q->whereIn('inventory_id', $productIds))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(self::TABLE . ' as wps')
                ->whereColumn('wps.inventory_id', 'website_products.inventory_id'))
            ->update(['status' => 1, 'updated_at' => $now]);

        return ['shown' => $shown, 'hidden' => $hidden];
    }

    /**
     * Products ki timing badlo (purani hata kar yehi). Khali $slots = timing hatao (hamesha dikhe).
     *
     * @param  int[]  $productIds
     * @param  array<int, array{day?: mixed, start?: mixed, end?: mixed}>  $slots
     */
    public function save(array $productIds, array $slots, int $companyId): void
    {
        if (!self::ready()) {
            throw new RuntimeException('Website timing is not set up yet.');
        }

        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if (empty($productIds)) {
            throw new RuntimeException('Select at least one product.');
        }
        $owned = DB::table('inventory_general')->whereIn('id', $productIds)->where('company_id', $companyId)->count();
        if ($owned !== count($productIds)) {
            throw new RuntimeException('Product not found.');
        }

        $clean = $this->clean($slots);

        DB::transaction(function () use ($productIds, $clean, $companyId) {
            DB::table(self::TABLE)->whereIn('inventory_id', $productIds)->delete();

            $now = date('Y-m-d H:i:s');
            $insert = [];
            foreach ($productIds as $productId) {
                foreach ($clean as $s) {
                    $insert[] = [
                        'company_id'   => $companyId,
                        'inventory_id' => $productId,
                        'day'          => $s['day'],
                        'start_time'   => $s['start'],
                        'end_time'     => $s['end'],
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ];
                }
            }
            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table(self::TABLE)->insert($chunk);
            }

            $this->sync($productIds);
        });
    }

    /**
     * @return list<array{day: ?int, start: string, end: string}>
     */
    private function clean(array $slots): array
    {
        if (count($slots) > self::MAX_SLOTS) {
            throw new RuntimeException('Too many time slots.');
        }

        $clean = [];
        foreach ($slots as $slot) {
            $day = $slot['day'] ?? null;
            $day = ($day === null || $day === '') ? null : (int) $day;
            $start = $this->time($slot['start'] ?? null);
            $end = $this->time($slot['end'] ?? null);

            if ($day !== null && !isset(self::DAYS[$day])) {
                throw new RuntimeException('Invalid day.');
            }
            if ($start === null || $end === null) {
                throw new RuntimeException('Enter both start and end time.');
            }
            if ($start === $end) {
                throw new RuntimeException("Start and end time can't be the same ({$start}).");
            }
            $clean[] = ['day' => $day, 'start' => $start, 'end' => $end];
        }

        $daily = array_filter($clean, fn ($s) => $s['day'] === null);
        if ($daily && count($daily) !== count($clean)) {
            throw new RuntimeException('Use either "every day" times or day-wise times, not both.');
        }

        return $clean;
    }

    private function time($value): ?string
    {
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d{2})?$/', $value)) {
            return null;
        }

        return substr($value, 0, 5);
    }

    /**
     * Product list ka badge: [id => ['text' => …, 'title' => …]]
     *
     * @param  int[]  $productIds
     */
    public function summaries(array $productIds): array
    {
        $out = [];
        foreach ($this->slots($productIds) as $productId => $slots) {
            $out[$productId] = $this->describe($slots);
        }

        return $out;
    }

    /** @return array{text: string, title: string} */
    public function describe(array $slots): array
    {
        $range = fn ($s) => $s['start'] . '–' . $s['end'];

        if ($slots[0]['day'] === null) {
            $times = implode(', ', array_map($range, $slots));
            return ['text' => $times, 'title' => 'Every day ' . $times];
        }

        $lines = [];
        foreach (self::DAYS as $num => $name) {
            $day = array_filter($slots, fn ($s) => $s['day'] === $num);
            $lines[] = $name . ': ' . ($day ? implode(', ', array_map($range, $day)) : 'hidden');
        }
        $days = count(array_unique(array_column($slots, 'day')));

        return ['text' => 'By day (' . $days . '/7)', 'title' => implode("\n", $lines)];
    }
}
