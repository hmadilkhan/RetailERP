<?php

namespace App\Services\AiAssistant\Tools;

use App\Models\AiAssistant\AiAssistantSetting;
use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\AssistantUser;
use App\Services\AiAssistant\SalesInsightService;
use Carbon\CarbonImmutable;

/** Shared input and output for the sales tools: period, branches, date basis, compact JSON. */
abstract class SalesTool extends Tool
{
    public function __construct(
        protected SalesInsightService $sales,
        protected AssistantAvailability $availability,
    ) {}

    /** @return array<string, array<string, mixed>> */
    protected static function periodProperties(): array
    {
        return [
            'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD (Pakistan dates).'],
            'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD, inclusive.'],
            'branch_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Branch ids from This session. Leave out for all branches this person may see.'],
            'date_basis' => ['type' => 'string', 'enum' => AiAssistantSetting::DATE_BASES, 'description' => 'receipt = date on the sale; opening = date of the shift it was rung up in (older reports). Leave out for the date basis selected in the chat.'],
        ];
    }

    /** @param  array<string, mixed>  $input */
    protected function basis(AssistantUser $user, array $input): string
    {
        return self::choice($input, 'date_basis', AiAssistantSetting::DATE_BASES) ?? $this->availability->dateBasis($user->companyId);
    }

    /**
     * What the figures cover, for the model to repeat accurately.
     *
     * @param  array<int, int>  $branches
     * @return array<string, mixed>
     */
    protected static function scopeInfo(AssistantUser $user, array $branches, CarbonImmutable $from, CarbonImmutable $to, string $basis): array
    {
        $today = CarbonImmutable::now('Asia/Karachi')->startOfDay();
        $info = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'days' => (int) $from->diffInDays($to) + 1,
            'date_basis' => $basis,
            'sales_counted' => app(SalesInsightService::class)->rule($branches) === 'booked'
                ? 'all orders except void / cancelled (this business does not mark orders Delivered, so booked orders are its sales)'
                : 'delivered orders only (orders still pending / processing are shown separately as booked_not_delivered)',
            'branches' => count($branches) === count($user->branchIds)
                ? 'all '.count($branches).' branches this person may see'
                : collect($branches)->map(fn ($id) => ($user->branchNames[$id] ?? "#{$id}")." ({$id})")->implode(', '),
        ];

        if ($to >= $today) {
            $info['note'] = $to > $today ? 'The period runs into the future; days after today have no sales yet.' : 'Today is included and is not over yet.';
        }

        return $info;
    }

    /**
     * The comparison period: the same dates a year earlier, or the period just before — for a
     * period that starts on the 1st within one month, the previous calendar month (the whole of
     * it for a whole month, the same days of it for month-to-date), otherwise the same number of
     * days just before.
     */
    protected static function comparePeriod(CarbonImmutable $from, CarbonImmutable $to, string $mode): ?array
    {
        if ($mode === 'last_year') {
            return [$from->subYear(), $to->subYear()];
        }

        if ($mode !== 'previous') {
            return null;
        }

        if ($from->day === 1 && $from->isSameMonth($to)) {
            $start = $from->subMonthNoOverflow()->startOfMonth();
            $end = $to->isSameDay($to->endOfMonth()) ? $start->endOfMonth() : $start->addDays($to->day - 1)->min($start->endOfMonth());

            return [$start, $end];
        }

        $days = (int) $from->diffInDays($to) + 1;

        return [$from->subDays($days), $from->subDay()];
    }

    /** How the comparison period is described to the model. */
    protected static function compareLabel(CarbonImmutable $from, CarbonImmutable $to, string $mode): string
    {
        if ($mode === 'last_year') {
            return 'same dates last year';
        }

        if ($from->day === 1 && $from->isSameMonth($to)) {
            return $to->isSameDay($to->endOfMonth()) ? 'the whole previous month' : 'the same days of the previous month';
        }

        return 'previous '.((int) $from->diffInDays($to) + 1).' days';
    }

    protected static function pct(float $part, float $whole): ?float
    {
        return abs($whole) < 0.005 ? null : round($part / $whole * 100, 1);
    }

    protected static function change(float $now, float $before): ?float
    {
        return abs($before) < 0.005 ? null : round(($now - $before) / abs($before) * 100, 1);
    }

    protected static function money(float $amount): float
    {
        return round($amount, 0);
    }

    protected static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
