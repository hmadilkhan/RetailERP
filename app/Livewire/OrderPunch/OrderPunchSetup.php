<?php

namespace App\Livewire\OrderPunch;

use App\Models\Company;
use App\Models\OrderPunchSetting;
use App\Services\OrderPunch\OrderPunchAvailability;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

// Super admin (roleId 1): Order Punch kis company ko mile. Company ke andar kaun dekhe = Roles (menu "Order Punch").
class OrderPunchSetup extends Component
{
    public $companyId = '';

    public function mount(): void
    {
        abort_unless((int) session('roleId') === 1, 403);
    }

    public function enable(): void
    {
        $this->save(true);
        session()->flash('punch_message', 'Order Punch turned on. It shows in the menu of this company (Sales → Order Punch) for roles that have the page.');
    }

    public function disable(?int $companyId = null): void
    {
        if ($companyId) {
            $this->companyId = (string) $companyId;
        }
        $this->save(false);
        session()->flash('punch_message', 'Order Punch turned off for this company. Orders already punched stay as they are.');
    }

    private function save(bool $enabled): void
    {
        abort_unless((int) session('roleId') === 1, 403);
        $this->validate(['companyId' => 'required|integer|exists:company,company_id'], [], ['companyId' => 'company']);

        $values = ['enabled' => $enabled];
        if ($enabled) {
            $values += ['enabled_by' => session('userid'), 'enabled_at' => now()];
        }

        OrderPunchSetting::updateOrCreate(['company_id' => (int) $this->companyId], $values);
        OrderPunchAvailability::forget();
    }

    public function render()
    {
        $ready = Schema::hasTable('order_punch_settings');
        $companies = Company::where('status_id', 1)->orderBy('name')->get(['company_id', 'name']);
        $settings = $ready ? OrderPunchSetting::where('enabled', true)->orderBy('company_id')->get() : collect();

        return view('livewire.order-punch.order-punch-setup', [
            'ready' => $ready,
            'companies' => $companies,
            'rows' => $settings->map(fn (OrderPunchSetting $s) => [
                'setting' => $s,
                'name' => $companies->firstWhere('company_id', $s->company_id)->name ?? ('#' . $s->company_id),
            ]),
            'selectedOn' => $this->companyId !== '' && $settings->contains('company_id', (int) $this->companyId),
        ])->layout('layouts.master-tailwind', [
            'title' => 'Order Punch Setup',
            'subtitle' => 'Choose which companies get the Order Punch screen.',
        ]);
    }
}
