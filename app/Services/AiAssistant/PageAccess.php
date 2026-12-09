<?php

namespace App\Services\AiAssistant;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Which pages the assistant may open in the person's browser (navigate).
 *
 * Checked on the server before the browser is asked: a menu page this login
 * has in its sidebar (MenuPages), a page under one ("/website/slider/..."
 * under "/website"), or a detail page a lookup tool links to — and then only
 * for a record of this company and the branches this login may see, because
 * some of those screens (e.g. /order-detail/{id}) do not check it themselves.
 */
class PageAccess
{
    /** Path words of links that act rather than show. */
    private const ACTS = '#(^|[/_.-])(delete|remove|destroy|change|status|update|void|cancel|approve|reject|logout|export|excel|pdf|print|download|csv|store|save|create|insert|add|assign|impersonate|switch|sync|post|lock|unlock|close|reset|send|import|upload|generate|clear)([/_.-]|$)#i';

    /**
     * Detail pages the lookup tools link to: pattern => whether the record
     * belongs to this login.
     *
     * @return array<string, Closure(AssistantUser, array<int, string>): bool>
     */
    private static function detailPages(): array
    {
        return [
            // POS / website order (sales_receipts.id): OrderController::orderdetails.
            '#^/order-detail/(\d+)$#' => fn (AssistantUser $user, array $m) => self::receiptIsTheirs($user, (int) $m[1]),
            // Product (inventory_general.slug): InventoryController::getData.
            '#^/edit-invent/([A-Za-z0-9_-]{1,190})$#' => fn (AssistantUser $user, array $m) => DB::table('inventory_general')
                ->where('slug', $m[1])->where('company_id', $user->companyId)->exists(),
            // Customer ledger (customers.slug): CustomersController::LedgerDetails.
            '#^/ledgerDetails/([A-Za-z0-9_-]{1,120})$#' => fn (AssistantUser $user, array $m) => self::customerIsTheirs($user, (int) DB::table('customers')->where('slug', $m[1])->value('id')),
        ];
    }

    /** The page as the browser should open it ("/orders-view?x=1"), or null when it is not a page path. */
    public static function normalise(string $page): ?string
    {
        $page = trim($page);

        // A full link to this same site is fine; its path is what counts.
        if (preg_match('#^https?://#i', $page)) {
            $host = parse_url($page, PHP_URL_HOST);

            if ($host === null || strcasecmp($host, (string) parse_url(url('/'), PHP_URL_HOST)) !== 0) {
                return null;
            }

            $query = parse_url($page, PHP_URL_QUERY);
            $page = (string) parse_url($page, PHP_URL_PATH).($query ? "?{$query}" : '');
        }

        // The app may sit under a folder: links are relative to it.
        $base = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        if ($base !== '' && str_starts_with($page, $base.'/')) {
            $page = substr($page, strlen($base));
        }

        if ($page === '' || $page[0] !== '/' || str_starts_with($page, '//') || str_contains($page, '..') || str_contains($page, '\\') || strlen($page) > 400 || preg_match('/[\x00-\x1f]/', $page)) {
            return null;
        }

        [$path, $query] = array_pad(explode('?', $page, 2), 2, null);
        $path = rtrim($path, '/') ?: '/';

        return $path.($query !== null && $query !== '' ? "?{$query}" : '');
    }

    /** Why this login may not open the page, or null when it may. */
    public static function refusal(AssistantUser $user, string $page): ?string
    {
        $normal = self::normalise($page);

        if ($normal === null) {
            return "\"{$page}\" is not a page of this system. Give a path such as /orders-view.";
        }

        $path = explode('?', $normal, 2)[0];

        if (isset($user->menu[$path])) {
            return null;
        }

        foreach (self::detailPages() as $pattern => $belongs) {
            if (preg_match($pattern, $path, $m)) {
                return $belongs($user, $m) ? null : "{$path} is not a record of this company and the branches this login may see.";
            }
        }

        foreach (array_keys($user->menu) as $menuPath) {
            if ($menuPath !== '/dashboard' && str_starts_with($path, $menuPath.'/')) {
                // Some old screens change data on a plain GET (e.g. /change-order-status/{id}/{status}):
                // a page under a menu page whose path says it acts is not opened.
                return preg_match(self::ACTS, substr($path, strlen($menuPath)))
                    ? "{$path} looks like an action (it may change data or download a file), so it is not opened. Ask the person to do it on the page."
                    : null;
            }
        }

        return "{$path} is not one of this login's menu pages or a page under one. Open a page listed under \"Menu pages you can open\", or a link a lookup tool gave.";
    }

    private static function receiptIsTheirs(AssistantUser $user, int $id): bool
    {
        return $id > 0 && $user->branchIds !== [] && DB::table('sales_receipts as r')
            ->join('branch as b', 'b.branch_id', '=', 'r.branch')
            ->where('r.id', $id)
            ->where('b.company_id', $user->companyId)
            ->whereIn('r.branch', $user->branchIds)
            ->exists();
    }

    private static function customerIsTheirs(AssistantUser $user, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return CustomerScope::isTheirs($user, $id);
    }
}
