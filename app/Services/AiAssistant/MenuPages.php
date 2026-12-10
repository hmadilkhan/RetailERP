<?php

namespace App\Services\AiAssistant;

use App\Models\Accounting\AccountingSetting;
use App\Support\AdminHiddenFeatures;
use App\View\Components\Sidebar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The menu pages this login has in its sidebar, the same way the sidebar
 * works them out (role_settings ∩ the company package's pages, accounting
 * pages only where accounting is on, the hidden billing pages, the AI
 * Assistant Access page only where the assistant is on). The assistant may
 * open these pages, and pages under them, and nothing else (PageAccess).
 *
 * Worked out from the session, while the request has it.
 */
class MenuPages
{
    /** @return array<string, string> path ("/orders-view") => title ("Sales Panel › POS Sales Receipts") */
    public static function forSession(): array
    {
        $companyId = (int) session('company_id');
        $roleId = (int) session('roleId');

        if (app()->bound('impersonate') && app('impersonate')->isImpersonating()) {
            $roleId = (int) (DB::table('user_authorization')->where('user_id', auth()->id())->value('role_id') ?? $roleId);
        }

        $package = DB::table('company')->where('company_id', $companyId)->value('package_id');
        $ids = $package
            ? DB::select('SELECT page_id FROM role_settings WHERE role_id = ? AND page_id IN (SELECT page_id FROM package_module_permissions WHERE package_id = ?)', [$roleId, $package])
            : DB::select('SELECT page_id FROM role_settings WHERE role_id = ?', [$roleId]);

        $pages = DB::table('pages_details')->whereIn('id', array_column($ids, 'page_id'))->get();

        if (! AccountingSetting::isEnabled($companyId)) {
            $pages = $pages->reject(fn ($page) => in_array($page->page_url, Sidebar::ACCOUNTING_PAGES, true))->values();
        }

        $pages = AdminHiddenFeatures::filterSidebarPages($pages);
        $pages = AssistantAvailability::filterSidebarPages($pages, $companyId);
        $pages = \App\Services\OrderPunch\OrderPunchAvailability::filterSidebarPages($pages, $companyId);

        return self::paths($pages->all());
    }

    /**
     * @param  array<int, object>  $pages  pages_details rows
     * @return array<string, string>
     */
    public static function paths(array $pages): array
    {
        $byId = collect($pages)->keyBy('id');
        $title = function (object $page) {
            $key = 'sidebar.'.Str::snake(strtolower((string) $page->page_name));
            $label = __($key);

            return is_string($label) && $label !== $key ? $label : (string) $page->page_name;
        };

        $menu = [];

        foreach ($pages as $page) {
            $url = trim((string) $page->page_url, " /");

            if ($url === '' || $url === '#' || str_contains($url, '..') || preg_match('#^[a-z]+://#i', $url)) {
                continue;
            }

            // Parents a page sits under, for a title the person recognises; a
            // page whose parent this login does not have is not in the sidebar.
            $chain = [$title($page)];
            $parent = (int) $page->parent_id;
            $hidden = false;

            for ($depth = 0; $parent !== 0 && $depth < 5; $depth++) {
                $up = $byId->get($parent);

                if (! $up) {
                    $hidden = true;
                    break;
                }

                array_unshift($chain, $title($up));
                $parent = (int) $up->parent_id;
            }

            if (! $hidden) {
                $menu['/'.$url] ??= implode(' › ', $chain);
            }
        }

        ksort($menu);

        return $menu;
    }
}
