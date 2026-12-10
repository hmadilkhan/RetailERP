<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/** Order Punch: company-wise on / off (super admin). */
class OrderPunchSetting extends Model
{
    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'enabled_at' => 'datetime',
    ];

    public static function forCompany($companyId): ?self
    {
        // Har page ke sidebar pe poocha jata hai — migration se pehle deploy ho to site na gire
        try {
            return static::where('company_id', $companyId)->first();
        } catch (QueryException $e) {
            return null;
        }
    }
}
