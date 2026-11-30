<?php

namespace App\Livewire\AiAssistant;

use App\Models\AiAssistant\AiAssistantUser;
use App\Services\AiAssistant\AssistantAvailability;
use App\Services\AiAssistant\AssistantUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

// AI Sales Assistant (AI.4): Admin / Sub-Admin (roles 2 / 17) kin users ko assistant dein. Woh khud hamesha use kar sakte hain.
class AiAssistantAccess extends Component
{
    public string $search = '';

    public function mount(): void
    {
        abort_unless(in_array((int) session('roleId'), AssistantUser::MANAGER_ROLES, true), 403);
    }

    public function toggle(int $userId): void
    {
        abort_unless(in_array((int) session('roleId'), AssistantUser::MANAGER_ROLES, true), 403);
        $companyId = (int) session('company_id');

        $member = DB::table('user_authorization')->where('user_id', $userId)->where('company_id', $companyId)->where('status_id', 1)->first();
        if (!$member || in_array((int) $member->role_id, [1, ...AssistantUser::MANAGER_ROLES], true)) {
            return; // not this company's user, or already has it always
        }

        $row = AiAssistantUser::where('company_id', $companyId)->where('user_id', $userId)->first();
        if ($row) {
            $row->delete();
        } else {
            AiAssistantUser::create(['company_id' => $companyId, 'user_id' => $userId, 'granted_by' => session('userid')]);
        }
    }

    public function render()
    {
        $companyId = (int) session('company_id');
        $availability = app(AssistantAvailability::class);
        $enabled = $availability->enabledFor($companyId);

        $users = collect();
        $granted = [];

        if ($enabled) {
            $users = DB::table('user_authorization as a')
                ->join('user_details as u', 'u.id', '=', 'a.user_id')
                ->leftJoin('user_roles as r', 'r.role_id', '=', 'a.role_id')
                ->leftJoin('branch as b', 'b.branch_id', '=', 'a.branch_id')
                ->where('a.company_id', $companyId)->where('a.status_id', 1)->where('a.role_id', '!=', 1)
                ->when(trim($this->search) !== '', function ($q) {
                    $term = '%'.trim($this->search).'%';
                    $q->where(fn ($w) => $w->where('u.fullname', 'like', $term)->orWhere('u.username', 'like', $term));
                })
                ->orderByRaw('a.role_id IN ('.implode(',', AssistantUser::MANAGER_ROLES).') DESC')
                ->orderBy('u.fullname')
                ->limit(300)
                ->get(['a.user_id', 'a.role_id', 'u.fullname', 'u.username', 'r.role', 'b.branch_name'])
                ->unique('user_id');

            $granted = AiAssistantUser::where('company_id', $companyId)->pluck('user_id')->map(fn ($id) => (int) $id)->flip()->all();
        }

        return view('livewire.ai-assistant.ai-assistant-access', [
            'enabled' => $enabled,
            'users' => $users,
            'granted' => $granted,
            'name' => $availability->name(),
            'today' => RateLimiter::attempts("ai-assistant-day:{$companyId}:".now('Asia/Karachi')->toDateString()),
            'limit' => $enabled ? $availability->dailyCalls($companyId) : 0,
        ])->layout('layouts.master-tailwind');
    }
}
