<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// AI Sales Assistant (AI.4) menu: AI Assistant Access (Operations, Users ke saath) — Admin / Sub-Admin (roles 2 / 17), har package.
// Sidebar me sirf tab dikhta hai jab company pe assistant on ho (layout + App\View\Components\Sidebar).
return new class extends Migration
{
    private const OPERATIONS_PAGE_ID = 4;
    private const URL = 'ai-assistant-access';
    private const ROLES = [2, 17];

    public function up(): void
    {
        if (!Schema::hasTable('pages_details')) {
            return;
        }

        $pageId = DB::table('pages_details')->where('page_url', self::URL)->value('id')
            ?? DB::table('pages_details')->insertGetId([
                'page_name' => 'AI Assistant Access',
                'page_url' => self::URL,
                'navclass' => 'navaiassistantaccess',
                'icofont' => 'icon-arrow-right',
                'parent_id' => self::OPERATIONS_PAGE_ID,
                'page_mode' => 'Child',
                'icofont_arrow' => 0,
            ]);

        foreach (self::ROLES as $roleId) {
            if (!DB::table('role_settings')->where('role_id', $roleId)->where('page_id', $pageId)->exists()) {
                DB::table('role_settings')->insert(['role_id' => $roleId, 'page_id' => $pageId]);
            }
        }

        // Every package that shows the Operations menu.
        foreach (DB::table('package_module_permissions')->where('page_id', self::OPERATIONS_PAGE_ID)->pluck('package_id')->unique() as $packageId) {
            if (!DB::table('package_module_permissions')->where('package_id', $packageId)->where('page_id', $pageId)->exists()) {
                DB::table('package_module_permissions')->insert(['package_id' => $packageId, 'page_id' => $pageId, 'status_id' => 1]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('pages_details')) {
            return;
        }

        $pageIds = DB::table('pages_details')->where('page_url', self::URL)->pluck('id');
        DB::table('role_settings')->whereIn('page_id', $pageIds)->delete();
        DB::table('package_module_permissions')->whereIn('page_id', $pageIds)->delete();
        DB::table('pages_details')->whereIn('id', $pageIds)->delete();
    }
};
