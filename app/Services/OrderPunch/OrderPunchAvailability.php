<?php

namespace App\Services\OrderPunch;

use App\Models\OrderPunchSetting;
use Illuminate\Support\Collection;

/**
 * Order Punch sirf us company ko jis pe super admin ne on kiya (Order Punch Setup).
 * Company ke andar kaun dekhe = role_settings (menu page "order-punch").
 */
class OrderPunchAvailability
{
    public const PAGE_URL = 'order-punch';

    /** @var array<int, bool> ek request me ek hi query (sidebar har page pe poochta hai) */
    private static array $memo = [];

    public static function enabledFor(int $companyId): bool
    {
        if ($companyId <= 0) {
            return false;
        }

        return self::$memo[$companyId] ??= (bool) OrderPunchSetting::forCompany($companyId)?->enabled;
    }

    public static function forget(): void
    {
        self::$memo = [];
    }

    public static function filterSidebarPages(Collection $pages, int $companyId): Collection
    {
        if (self::enabledFor($companyId)) {
            return $pages;
        }

        return $pages->reject(fn ($page) => ($page->page_url ?? null) === self::PAGE_URL)->values();
    }
}
