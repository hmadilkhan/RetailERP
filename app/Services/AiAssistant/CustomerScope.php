<?php

namespace App\Services\AiAssistant;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which customers belong to this login's company. customers.company_id is
 * blank in many companies, so a customer without one belongs to the company
 * of the user who created it (as the legacy customers screen works it out,
 * app/Customer.php getcustomers). Customers are company-wide: a login limited
 * to some branches still finds them, but sees only its branches' orders.
 */
class CustomerScope
{
    public static function apply(Builder $query, AssistantUser $user, string $alias = 'c'): Builder
    {
        return $query->where(function (Builder $where) use ($user, $alias) {
            $where->where("{$alias}.company_id", $user->companyId)
                ->orWhere(function (Builder $blank) use ($user, $alias) {
                    $blank->where(fn (Builder $none) => $none->whereNull("{$alias}.company_id")->orWhere("{$alias}.company_id", 0))
                        ->whereIn("{$alias}.user_id", DB::table('user_authorization')->select('user_id')->where('company_id', $user->companyId));
                });
        });
    }

    /**
     * This company's customers matching a name, a mobile number or a
     * membership card number, best matches first.
     *
     * @return array<int, int>
     */
    public static function search(AssistantUser $user, string $text, int $limit = 50): array
    {
        $text = trim($text);
        $query = self::apply(DB::table('customers as c'), $user);
        $digits = preg_replace('/\D/', '', $text);

        if (strlen($digits) >= 7 && preg_match('/^[\d\s+\-()]+$/', $text)) {
            $phone = substr($digits, -10);
            $query->where(fn (Builder $q) => $q->where('c.mobile', 'like', "%{$phone}")->orWhere('c.phone', 'like', "%{$phone}")
                ->orWhere('c.alternate_number', 'like', "%{$phone}")->orWhere('c.membership_card_no', $digits));
        } elseif ($text !== '') {
            $like = '%'.addcslashes($text, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('c.name', 'like', $like)->orWhere('c.membership_card_no', $text))
                ->orderByRaw('c.name = ? DESC, c.name LIKE ? DESC', [$text, addcslashes($text, '%_\\').'%']);
        } else {
            return [];
        }

        return $query->orderByDesc('c.id')->limit($limit)->pluck('c.id')->map(fn ($id) => (int) $id)->all();
    }

    public static function isTheirs(AssistantUser $user, int $id): bool
    {
        return $id > 0 && self::apply(DB::table('customers as c')->where('c.id', $id), $user)->exists();
    }
}
