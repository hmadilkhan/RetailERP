<?php

namespace App\View\Components;

use App\Models\Accounting\AccountingSetting;
use Illuminate\View\Component;
use Illuminate\Support\Facades\DB;

class Sidebar extends Component
{
    const ACCOUNTING_PAGES = ['chart-of-accounts', 'fiscal-years', 'journal-entries', 'general-ledger', 'posting-rules', 'financial-statements', 'opening-balances', 'inventory-valuation', 'bank-reconciliation', 'fixed-assets', 'cost-centers', 'budgets', 'quickbooks-sync', 'accounting-health'];

    public function __construct()
    {
        //
    }

    public function render()
    {
        $roleId = session('roleId');

        // Impersonate ke waqt impersonated user ka actual role DB se lo
        if (app('impersonate')->isImpersonating()) {
            $roleId = DB::table('user_authorization')
                ->where('user_id', auth()->id())
                ->value('role_id') ?? $roleId;
        }

        $checkPackage = DB::table("company")->where("company_id", session("company_id"))->whereNotNull("package_id")->get();
        if (count($checkPackage) > 0) {
            $pageid = DB::select('SELECT page_id from role_settings WHERE role_id = ? and page_id IN (SELECT page_id FROM `package_module_permissions` where package_id = ?) ORDER BY page_id;', [$roleId, $checkPackage[0]->package_id]);
        } else {
            $pageid = DB::select('SELECT page_id from role_settings WHERE role_id = ? ORDER BY page_id', [$roleId]);
        }

        $array = [];
        foreach ($pageid as $value) {
            array_push($array, $value->page_id);
        }

        $result = DB::table('pages_details')->whereIN('id', $array)->get();

        // Accounting (Phase 1.1) company-wise module hai — off ho to us ke pages menu me na dikhao
        if (!AccountingSetting::isEnabled(session('company_id'))) {
            $result = $result->reject(fn ($page) => in_array($page->page_url, self::ACCOUNTING_PAGES))->values();
        }

        // Temporary: Admin ke liye Billing Section chhupao
        $result = \App\Support\AdminHiddenFeatures::filterSidebarPages($result);

        // AI Assistant Access sirf jab company pe assistant on ho
        $result = \App\Services\AiAssistant\AssistantAvailability::filterSidebarPages($result, (int) session('company_id'));

        // Order Punch sirf jis company pe super admin ne on kiya
        $result = \App\Services\OrderPunch\OrderPunchAvailability::filterSidebarPages($result, (int) session('company_id'));

        return view('components.sidebar', compact('result'));
    }
}
