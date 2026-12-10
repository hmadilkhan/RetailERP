<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Order Punch menu:
//  - "Order Punch" — Sales / Orders (103) me, POS Sales Receipts (orders-view) ke roles / packages ke saath;
//    sidebar me sirf us company ko dikhta hai jis pe super admin ne on kiya (OrderPunchAvailability).
//  - "Order Punch Setup" — Operations (4) me, Accounting Setup jaisa (sirf super admin).
return new class extends Migration
{
    private const PAGES = [
        [
            'name' => 'Order Punch',
            'url' => 'order-punch',
            'navclass' => 'navorderpunch',
            'parent' => 103,
            'mirror' => 'orders-view',
        ],
        [
            'name' => 'Order Punch Setup',
            'url' => 'order-punch-setup',
            'navclass' => 'navorderpunchsetup',
            'parent' => 4,
            'mirror' => 'accounting-setup',
        ],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('pages_details')) {
            return;
        }

        foreach (self::PAGES as $page) {
            $pageId = DB::table('pages_details')->where('page_url', $page['url'])->value('id')
                ?? DB::table('pages_details')->insertGetId([
                    'page_name' => $page['name'],
                    'page_url' => $page['url'],
                    'navclass' => $page['navclass'],
                    'icofont' => 'icon-arrow-right',
                    'parent_id' => $page['parent'],
                    'page_mode' => 'Child',
                    'icofont_arrow' => 0,
                ]);

            $mirrorId = DB::table('pages_details')->where('page_url', $page['mirror'])->value('id');
            if (!$mirrorId) {
                continue;
            }

            foreach (DB::table('role_settings')->where('page_id', $mirrorId)->pluck('role_id')->unique() as $roleId) {
                if (!DB::table('role_settings')->where('role_id', $roleId)->where('page_id', $pageId)->exists()) {
                    DB::table('role_settings')->insert(['role_id' => $roleId, 'page_id' => $pageId]);
                }
            }

            foreach (DB::table('package_module_permissions')->where('page_id', $mirrorId)->pluck('package_id')->unique() as $packageId) {
                if (!DB::table('package_module_permissions')->where('package_id', $packageId)->where('page_id', $pageId)->exists()) {
                    DB::table('package_module_permissions')->insert(['package_id' => $packageId, 'page_id' => $pageId, 'status_id' => 1]);
                }
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('pages_details')) {
            return;
        }

        $pageIds = DB::table('pages_details')->whereIn('page_url', array_column(self::PAGES, 'url'))->pluck('id');
        DB::table('role_settings')->whereIn('page_id', $pageIds)->delete();
        DB::table('package_module_permissions')->whereIn('page_id', $pageIds)->delete();
        DB::table('pages_details')->whereIn('id', $pageIds)->delete();
    }
};
