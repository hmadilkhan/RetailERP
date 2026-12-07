<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Receipt dhoondna: `sales_receipts.id` (unique) ya purana `receipt_no`.
 *
 * `receipt_no` POS app timestamp se banata hai (YYYYMMDDHHMMSS) aur kai companies me same hota hai
 * (2026-12: 5,000+ shared numbers; /print pe doosri company ki slip khulti thi). Naye links `id`
 * bhejte hain; purane links / bookmarks `receipt_no` — un ke liye fallback.
 *
 *  - sirf ankon wala aur <= 8 digit  -> `id` (asli receipt_no 14+ digit ka hota hai)
 *  - warna                            -> `receipt_no`, login user ki company me; ek se zyada
 *                                       milen to sabse nayi. Super admin (roleId 1): pehle apni
 *                                       session company, phir koi bhi company.
 * Non-super-admin ko doosri company ki receipt kabhi nahi milti (null).
 */
class ReceiptLookup
{
    /** @return object|null {id, receipt_no, company_id} */
    public static function find($value)
    {
        $value = trim(str_replace('{{1}}', '', (string) $value));
        if ($value === '') {
            return null;
        }

        $companyId = (int) session('company_id');
        $isSuperAdmin = (int) session('roleId') === 1;

        $query = DB::table('sales_receipts as sr')
            ->join('branch as b', 'b.branch_id', '=', 'sr.branch')
            ->select('sr.id', 'sr.receipt_no', 'b.company_id');

        if (ctype_digit($value) && strlen($value) <= 8) {
            $row = $query->where('sr.id', (int) $value)->first();
        } else {
            $query->where('sr.receipt_no', $value);
            if (!$isSuperAdmin) {
                $query->where('b.company_id', $companyId);
            } else {
                $query->orderByRaw('(b.company_id = ?) DESC', [$companyId]);
            }
            $row = $query->orderByDesc('sr.id')->first();
        }

        if (!$row) {
            return null;
        }
        if (!$isSuperAdmin && (int) $row->company_id !== $companyId) {
            return null;
        }

        return $row;
    }
}
