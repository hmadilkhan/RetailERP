<?php

namespace App\Services\AiAssistant\Speech;

use App\Services\AiAssistant\AssistantUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Words the transcriber is told to expect before it hears the person: sales
 * words, and the names in this company's own data (branches, departments,
 * the products that sold most lately). ssis learnt this the hard way: told
 * only the menu titles, the transcriber heard names wrongly.
 */
class SpeechVocabulary
{
    public const TERMS = ['sales', 'discount', 'branch', 'overview', 'receipt', 'shift', 'average bill', 'top products', 'customers', 'stock', 'profit', 'forecast', 'combo', 'deal'];

    /** Whisper-style models read only the end of a long prompt, so the list is kept short. */
    private const MAX_CHARS = 1200;

    /** @return array<int, string> */
    public function for(AssistantUser $user): array
    {
        $names = Cache::remember("ai-assistant-words:{$user->companyId}:{$user->userId}", 600, fn () => $this->names($user));
        $words = [];
        $length = 0;

        foreach ([...self::TERMS, ...$names] as $word) {
            $length += mb_strlen($word) + 2;

            if ($length > self::MAX_CHARS) {
                break;
            }

            $words[] = $word;
        }

        return $words;
    }

    /** A recording with no speech can come back as the hint itself: nothing was said. */
    public static function isEcho(string $text, array $words): bool
    {
        $normal = fn (string $s) => mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $s));
        $said = $normal($text);

        return $said === '' || ($words !== [] && str_contains($normal(implode(',', $words)), $said) && mb_strlen($said) > 20);
    }

    /** @return array<int, string> */
    private function names(AssistantUser $user): array
    {
        try {
            $branches = array_values($user->branchNames);
            $departments = DB::table('inventory_department')->where('company_id', $user->companyId)->where('status', 1)
                ->orderBy('department_name')->limit(30)->pluck('department_name')->all();
            // The products that sold most in the last 60 days, in these branches.
            $products = DB::table('sales_receipts as r')
                ->join('sales_receipt_details as d', 'd.receipt_id', '=', 'r.id')
                ->join('inventory_general as g', 'g.id', '=', 'd.item_code')
                ->whereIn('r.branch', $user->branchIds ?: [0])
                ->where('r.date', '>=', now('Asia/Karachi')->subDays(60)->toDateString())
                ->where('r.status', 4)
                ->groupBy('g.product_name')
                ->orderByRaw('COUNT(*) DESC')
                ->limit(40)
                ->pluck('g.product_name')->all();
        } catch (Throwable) {
            return [];
        }

        // Names without the Urdu half some products carry ("Naan Roti - نان روٹی").
        $clean = fn ($name) => trim(preg_replace('/\s+-\s+\p{Arabic}.*$/u', '', (string) $name));

        return collect([...$branches, ...$departments, ...$products])->map($clean)->filter()->unique()->values()->all();
    }
}
