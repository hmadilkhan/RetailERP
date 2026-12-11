<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/** Order Punch: company-wise on / off (super admin). */
class OrderPunchSetting extends Model
{
    protected $guarded = [];

    /** Form ke fields jo super admin company-wise dikha sakta hai (band = chhupa, default lagta hai) */
    public const FIELD_OPTIONS = [
        'show_branch' => 'Branch',
        'show_order_type' => 'Order type',
        'show_status' => 'Status',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'show_branch' => 'boolean',
        'show_order_type' => 'boolean',
        'show_status' => 'boolean',
        'enabled_at' => 'datetime',
    ];

    private static ?bool $hasFieldOptions = null;

    /** Field options wale columns ban chuke (migration 2026_12_11_100000)? */
    public static function hasFieldOptions(): bool
    {
        if (static::$hasFieldOptions === null) {
            try {
                static::query()->select('show_branch')->limit(1)->get();
                static::$hasFieldOptions = true;
            } catch (QueryException $e) {
                static::$hasFieldOptions = false;
            }
        }

        return static::$hasFieldOptions;
    }

    /** ['show_branch' => bool, …] — row ya column (migration se pehle) na ho to sab false */
    public static function fieldOptions($companyId): array
    {
        $setting = static::forCompany($companyId);
        $options = [];
        foreach (array_keys(self::FIELD_OPTIONS) as $key) {
            $options[$key] = (bool) ($setting?->getAttribute($key) ?? false);
        }

        return $options;
    }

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
