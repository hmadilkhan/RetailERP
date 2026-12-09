<?php

namespace App\Services\AiAssistant\Tools;

use App\Services\AiAssistant\AssistantUser;
use Illuminate\Support\Facades\DB;

/**
 * Lookup tools (AI.7): one order, customer, product or shift, found by what
 * the person remembers. Read-only, this company and the branches this login
 * may see only; every query is capped with MariaDB's max_statement_time.
 */
abstract class LookupTool extends Tool
{
    /** sales_order_status names (1 Pending … 14 Sales Return). */
    protected const STATUS = [
        1 => 'Pending', 2 => 'Processing', 3 => 'Ready for Delivery', 4 => 'Delivered', 5 => 'Cancelled', 6 => 'Dispatched',
        7 => 'Hold', 8 => 'Unhold', 9 => 'Rider assigned', 10 => 'Picked up', 12 => 'Void', 14 => 'Sales Return',
    ];

    /** @return array<int, object> */
    protected static function select(string $sql, array $bindings = []): array
    {
        $seconds = max(1, (int) round((int) config('ai_assistant.query_timeout_ms') / 1000));

        return DB::select("SET STATEMENT max_statement_time = {$seconds} FOR {$sql}", $bindings);
    }

    /** @param  array<int, int>  $ids */
    protected static function ids(array $ids): string
    {
        return implode(',', array_map('intval', $ids ?: [0]));
    }

    protected static function status(object $receipt): string
    {
        $status = (int) $receipt->status;

        if ($status === 4 && (int) $receipt->void_receipt === 1) {
            return 'Void';
        }

        return self::STATUS[$status] ?? "status {$status}";
    }

    protected static function text(array $input, string $key, int $max = 100): string
    {
        $value = $input[$key] ?? '';

        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }

    protected static function money(float|int|string|null $amount): float
    {
        return round((float) $amount, 2);
    }

    protected static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** "0300-1234567", "+92 300 1234567" → "3001234567": the last ten digits a mobile is matched on. */
    protected static function phoneDigits(string $text): ?string
    {
        $digits = preg_replace('/\D/', '', $text);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }

    protected static function branchName(AssistantUser $user, int|string|null $id): string
    {
        return $user->branchNames[(int) $id] ?? "#{$id}";
    }
}
