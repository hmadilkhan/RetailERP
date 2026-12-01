<?php

namespace App\Livewire\AiAssistant;

use App\Models\AiAssistant\AiAssistantSetting;
use App\Models\AiAssistant\AiConversation;
use App\Models\Company;
use App\Services\AiAssistant\AssistantAvailability;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

// Super admin (roleId 1): AI Sales Assistant company pe on / off, sales ki date basis ka default, daily limit.
class AiAssistantSetup extends Component
{
    public $companyId = '';
    public $dateBasis = 'receipt';
    public $dailyCalls = '';
    public $businessNote = '';
    public $saleRule = 'auto';

    public function mount(): void
    {
        abort_unless((int) session('roleId') === 1, 403);
    }

    public function updatedCompanyId(): void
    {
        $this->resetErrorBag();
        $setting = AiAssistantSetting::forCompany((int) $this->companyId);
        $this->dateBasis = $setting->date_basis ?? 'receipt';
        $this->dailyCalls = $setting?->daily_calls ?? '';
        $this->businessNote = $setting?->business_note ?? '';
        $this->saleRule = $setting?->sale_rule ?? 'auto';
    }

    public function enable(): void
    {
        $this->save(true);
        session()->flash('ai_message', 'AI Assistant turned on. Admin / Sub-Admin of this company can use it now.');
    }

    public function disable(): void
    {
        $this->save(false);
        session()->flash('ai_message', 'AI Assistant turned off for this company. Chats are kept.');
    }

    public function saveSettings(): void
    {
        $this->save(null);
        session()->flash('ai_message', 'Settings saved.');
    }

    private function save(?bool $enabled): void
    {
        abort_unless((int) session('roleId') === 1, 403);
        $this->validate([
            'companyId' => 'required|integer|exists:company,company_id',
            'dateBasis' => 'required|in:'.implode(',', AiAssistantSetting::DATE_BASES),
            'dailyCalls' => 'nullable|integer|min:1|max:100000',
            'businessNote' => 'nullable|string|max:500',
            'saleRule' => 'required|in:'.implode(',', \App\Services\AiAssistant\SalesInsightService::RULES),
        ], [], ['companyId' => 'company', 'dailyCalls' => 'daily limit', 'businessNote' => 'about the business']);

        $values = [
            'date_basis' => $this->dateBasis,
            'daily_calls' => $this->dailyCalls === '' ? null : (int) $this->dailyCalls,
            'business_note' => trim((string) $this->businessNote) ?: null,
        ];

        if (Schema::hasColumn('ai_assistant_settings', 'sale_rule')) {
            $values['sale_rule'] = $this->saleRule;
            \Illuminate\Support\Facades\Cache::forget('ai-sale-rule:'.(int) $this->companyId);
        }

        if ($enabled !== null) {
            $values['enabled'] = $enabled;
        }

        if ($enabled) {
            $values += ['enabled_by' => session('userid'), 'enabled_at' => now()];
        }

        AiAssistantSetting::updateOrCreate(['company_id' => (int) $this->companyId], $values);
        AssistantAvailability::forget();
    }

    /** What auto finds for the company (last 60 days), shown next to the choice. */
    private function detected(int $companyId): ?array
    {
        try {
            return \Illuminate\Support\Facades\Cache::remember("ai-sale-rule-detail:{$companyId}", 600, fn () => app(\App\Services\AiAssistant\SalesInsightService::class)->detectRule($companyId));
        } catch (\Throwable) {
            return null;
        }
    }

    public function render()
    {
        $ready = Schema::hasTable('ai_assistant_settings');
        $companies = Company::where('status_id', 1)->orderBy('name')->get(['company_id', 'name']);
        $settings = $ready ? AiAssistantSetting::orderByDesc('enabled')->orderBy('company_id')->get() : collect();
        $today = now('Asia/Karachi')->toDateString();

        $rows = $settings->map(fn (AiAssistantSetting $setting) => [
            'setting' => $setting,
            'name' => $companies->firstWhere('company_id', $setting->company_id)->name ?? ('#'.$setting->company_id),
            'today' => RateLimiter::attempts("ai-assistant-day:{$setting->company_id}:{$today}"),
            'chats' => AiConversation::where('company_id', $setting->company_id)->count(),
        ]);

        return view('livewire.ai-assistant.ai-assistant-setup', [
            'ready' => $ready,
            'configured' => app(AssistantAvailability::class)->configured(),
            'companies' => $companies,
            'rows' => $rows,
            'selected' => $this->companyId ? $settings->firstWhere('company_id', (int) $this->companyId) : null,
            'detected' => $this->companyId && $ready ? $this->detected((int) $this->companyId) : null,
            'defaultDaily' => (int) config('ai_assistant.daily_calls'),
        ])->layout('layouts.master-tailwind');
    }
}
