<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\SalesInsightService;
use Carbon\CarbonImmutable;

/** Shifts (till openings) per terminal: which are open, sales and cash in each, the last closings (AI.7). */
class ShiftStatusTool extends LookupTool
{
    public const NAME = 'shift_status';

    /** A shift still open after this many days was most likely never closed. */
    private const STALE_DAYS = 3;

    private const MAX_TERMINALS = 30;

    protected function description(): string
    {
        return 'Shifts (till openings) of each POS terminal in the branches this login sees: whether the latest shift is open or closed, when it was opened / closed, '
            .'the opening float, the orders rung up in the shift by payment mode (any status but void / cancelled), how many of them are delivered (counted as sales), voids, '
            .'cash in / out, returns, and the cash declared at closing. Shift figures follow the shift, not the receipt date. '
            .'The till\'s expected cash is not worked out here (the Sales Details screen adds cash taken for orders delivered later, advance bookings, expenses and delivery): '
            .'for it, open that screen if the person has it.';
    }

    protected function properties(): array
    {
        return [
            'date' => ['type' => 'string', 'description' => 'Optional, Y-m-d: the shifts opened on this date. Default: each terminal\'s latest shift.'],
            'terminal' => ['type' => 'string', 'description' => 'Optional: part of a terminal\'s name.'],
            'branch_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Only these branches (from This session). Default: all the person may see.'],
        ];
    }

    public function run(AssistantUser $user, array $input): string
    {
        $branches = self::branches($user, $input);
        $date = isset($input['date']) && $input['date'] !== '' ? self::date($input, 'date')->toDateString() : null;
        $name = self::text($input, 'terminal', 60);
        $in = self::ids($branches);

        $bindings = [];
        $byName = '';
        if ($name !== '') {
            $byName = 'AND t.terminal_name LIKE ?';
            $bindings[] = '%'.addcslashes($name, '%_\\').'%';
        }

        $terminals = collect(self::select("
            SELECT t.terminal_id, t.terminal_name, t.branch_id
            FROM terminal_details t
            WHERE t.branch_id IN ({$in}) AND t.status_id = 1 AND t.deleted_at IS NULL {$byName}
            ORDER BY t.branch_id, t.terminal_name LIMIT ".(self::MAX_TERMINALS + 1), $bindings))->keyBy('terminal_id');

        if ($terminals->isEmpty()) {
            return self::json(['shifts' => [], 'note' => 'No active terminal matches in these branches.']);
        }

        $tids = self::ids($terminals->keys()->all());

        // Each terminal's latest shift, or the shifts opened on the date asked.
        $openings = $date === null
            ? self::select("SELECT so.* FROM sales_opening so JOIN (SELECT terminal_id, MAX(opening_id) AS id FROM sales_opening WHERE terminal_id IN ({$tids}) GROUP BY terminal_id) last ON last.id = so.opening_id")
            : self::select("SELECT so.* FROM sales_opening so WHERE so.terminal_id IN ({$tids}) AND so.date = ? ORDER BY so.opening_id", [$date]);

        if ($openings === []) {
            return self::json(['shifts' => [], 'note' => $date ? "No shift was opened on {$date} in these branches." : 'These terminals have no shifts.']);
        }

        $oids = self::ids(array_map(fn ($o) => (int) $o->opening_id, $openings));

        // Everything rung up in the shift but voided / cancelled, by payment mode.
        $sales = collect(self::select('
            SELECT r.opening_id, p.payment_mode, COUNT(*) AS receipts, SUM(r.total_amount + 0) AS net
            FROM sales_receipts r LEFT JOIN sales_payment p ON p.payment_id = r.payment_id
            WHERE r.opening_id IN ('.$oids.') AND r.branch IN ('.$in.') AND NOT '.SalesInsightService::VOID.' AND r.status <> 5
            GROUP BY r.opening_id, p.payment_mode'))->groupBy('opening_id');

        $other = collect(self::select('
            SELECT r.opening_id,
                SUM('.SalesInsightService::SALE.') AS delivered, SUM(CASE WHEN '.SalesInsightService::SALE.' THEN r.total_amount + 0 ELSE 0 END) AS delivered_amount,
                SUM('.SalesInsightService::VOID.') AS voids, SUM(CASE WHEN '.SalesInsightService::VOID.' THEN r.total_amount + 0 ELSE 0 END) AS void_amount,
                SUM('.SalesInsightService::OPEN.') AS pending, SUM(CASE WHEN '.SalesInsightService::OPEN.' THEN r.total_amount + 0 ELSE 0 END) AS pending_amount
            FROM sales_receipts r WHERE r.opening_id IN ('.$oids.') AND r.branch IN ('.$in.') GROUP BY r.opening_id'))->keyBy('opening_id');

        $sum = fn (string $table, string $column) => collect(self::select("SELECT opening_id, SUM({$column} + 0) AS amount FROM {$table} WHERE opening_id IN ({$oids}) GROUP BY opening_id"))
            ->mapWithKeys(fn ($row) => [(int) $row->opening_id => (float) $row->amount]);
        $cashIn = $sum('sales_cash_in', 'amount');
        $cashOut = $sum('sales_cash_out', 'amount');
        $returns = $sum('sales_return', 'amount');

        // A few shifts have two closing rows: the last one counts.
        $closings = collect(self::select("SELECT c.* FROM sales_closing c JOIN (SELECT opening_id, MAX(closing_id) AS id FROM sales_closing WHERE opening_id IN ({$oids}) GROUP BY opening_id) last ON last.id = c.closing_id"))
            ->keyBy('opening_id');

        $today = CarbonImmutable::now('Asia/Karachi');
        $shifts = [];

        foreach ($openings as $o) {
            $terminal = $terminals->get($o->terminal_id);
            $closing = $closings->get($o->opening_id);
            $open = (int) $o->status === 1 && ! $closing;
            $byMode = $sales->get($o->opening_id, collect());
            $float = (float) $o->balance;
            $x = $other->get($o->opening_id);
            $stale = $open && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $o->date)
                && CarbonImmutable::parse($o->date, 'Asia/Karachi')->diffInDays($today) > self::STALE_DAYS;

            $shifts[] = array_filter([
                'terminal' => $terminal?->terminal_name ?? "#{$o->terminal_id}",
                'branch' => self::branchName($user, $terminal?->branch_id),
                'shift_id' => (int) $o->opening_id,
                'state' => $open ? ($stale ? 'open, but opened '.$o->date.' — most likely never closed' : 'open') : 'closed',
                'opened' => trim("{$o->date} {$o->time}"),
                'closed' => $closing ? trim("{$closing->date} {$closing->time}") : null,
                'opening_float' => self::money($float),
                'orders_rung_up' => [
                    'orders' => (int) $byMode->sum('receipts'),
                    'amount' => self::money($byMode->sum('net')),
                    'by_payment' => $byMode->mapWithKeys(fn ($m) => [($m->payment_mode ?: 'Other') => self::money($m->net)])->all() ?: null,
                ],
                'of_which_delivered' => ['orders' => (int) ($x->delivered ?? 0), 'amount' => self::money($x->delivered_amount ?? 0)],
                'voids' => $x && (int) $x->voids ? ['receipts' => (int) $x->voids, 'amount' => self::money($x->void_amount)] : null,
                'pending_orders' => $x && (int) $x->pending ? ['orders' => (int) $x->pending, 'amount' => self::money($x->pending_amount)] : null,
                'cash_in' => self::money($cashIn->get((int) $o->opening_id, 0)),
                'cash_out' => self::money($cashOut->get((int) $o->opening_id, 0)),
                'returns' => self::money($returns->get((int) $o->opening_id, 0)),
                'declared_at_closing' => $closing ? self::money($closing->balance) : null,
            ], fn ($v) => $v !== null);
        }

        $staleCount = (int) (self::select("
            SELECT COUNT(*) AS n FROM sales_opening so
            WHERE so.terminal_id IN ({$tids}) AND so.status = 1 AND so.date LIKE '____-__-__' AND so.date < ?
              AND NOT EXISTS (SELECT 1 FROM sales_closing c WHERE c.opening_id = so.opening_id)", [$today->subDays(self::STALE_DAYS)->toDateString()])[0]->n ?? 0);

        return self::json(array_filter([
            'shifts' => $shifts,
            'more_terminals' => $terminals->count() > self::MAX_TERMINALS ? 'Only the first '.self::MAX_TERMINALS.' terminals: name a branch or terminal.' : null,
            'old_shifts_never_closed' => $staleCount ?: null,
            'note' => 'Delivered = counted as a sale, as in the sales tools. pending_orders are booked in the shift and not delivered yet.',
        ], fn ($v) => $v !== null));
    }
}
