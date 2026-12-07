<?php

namespace App\Livewire\Sales;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Service Types setup (Normal / Urgent / Stain / Staff …): table `sales_receipt_service_types` (company-wise).
 * POS webservice sirf active (status = 1) types company ke hisaab se uthata hai aur order pe `sales_receipts_services` likhta hai.
 * `price` column int hai (decimal nahi) — isliye price sirf poora number.
 * Jo type orders pe lag chuka hai use delete nahi karte (purane orders ka naam ghaib ho jayega) — sirf Inactive.
 */
class ServiceTypes extends Component
{
    public const ROLES = [1, 2, 17];

    public string $newName = '';
    public string $newPrice = '0';
    public ?int $editId = null;
    public string $editName = '';
    public string $editPrice = '0';

    public function mount(): void
    {
        $this->authorizeRole();
    }

    public function add(): void
    {
        $this->authorizeRole();
        $this->validate(['newName' => 'required|string|max:100', 'newPrice' => 'required|integer|min:0|max:9999999'], [], ['newName' => 'name', 'newPrice' => 'price']);
        $name = trim($this->newName);
        if ($this->nameTaken($name)) {
            $this->addError('newName', 'This service type already exists.');
            return;
        }
        DB::table('sales_receipt_service_types')->insert([
            'company_id' => $this->companyId(), 'name' => $name, 'price' => (int) $this->newPrice, 'status' => 1, 'created_at' => now(),
        ]);
        $this->newName = '';
        $this->newPrice = '0';
        session()->flash('st_message', "Service type \"{$name}\" added. POS will show it after its next sync.");
    }

    public function edit(int $id): void
    {
        $row = $this->row($id);
        if (!$row) {
            return;
        }
        $this->resetErrorBag();
        $this->editId = $id;
        $this->editName = (string) $row->name;
        $this->editPrice = (string) (int) $row->price;
    }

    public function cancelEdit(): void
    {
        $this->editId = null;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->authorizeRole();
        if (!$this->editId || !$this->row($this->editId)) {
            return;
        }
        $this->validate(['editName' => 'required|string|max:100', 'editPrice' => 'required|integer|min:0|max:9999999'], [], ['editName' => 'name', 'editPrice' => 'price']);
        $name = trim($this->editName);
        if ($this->nameTaken($name, $this->editId)) {
            $this->addError('editName', 'This service type already exists.');
            return;
        }
        DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->where('id', $this->editId)
            ->update(['name' => $name, 'price' => (int) $this->editPrice, 'updated_at' => now()]);
        $this->editId = null;
        session()->flash('st_message', 'Service type updated.');
    }

    public function toggle(int $id): void
    {
        $this->authorizeRole();
        $row = $this->row($id);
        if (!$row) {
            return;
        }
        DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->where('id', $id)
            ->update(['status' => (int) $row->status === 1 ? 0 : 1, 'updated_at' => now()]);
    }

    public function delete(int $id): void
    {
        $this->authorizeRole();
        if (!$this->row($id) || DB::table('sales_receipts_services')->where('service_type_id', $id)->exists()) {
            return; // orders pe laga hua — sirf Inactive ho sakta hai
        }
        DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->where('id', $id)->delete();
        session()->flash('st_message', 'Service type deleted.');
    }

    #[Title('Service Types')]
    public function render()
    {
        $types = DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->orderBy('id')->get();
        $usage = $types->isEmpty() ? collect() : DB::table('sales_receipts_services')
            ->whereIn('service_type_id', $types->pluck('id')->all())
            ->groupBy('service_type_id')->selectRaw('service_type_id, COUNT(*) AS n')->pluck('n', 'service_type_id');

        return view('livewire.sales.service-types', ['types' => $types, 'usage' => $usage])->layout('layouts.master-tailwind');
    }

    private function row(int $id): ?object
    {
        return DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->where('id', $id)->first();
    }

    private function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return DB::table('sales_receipt_service_types')->where('company_id', $this->companyId())->where('name', $name)
            ->when($exceptId, fn ($q) => $q->where('id', '<>', $exceptId))->exists();
    }

    private function companyId(): int
    {
        return (int) session('company_id');
    }

    private function authorizeRole(): void
    {
        abort_unless(in_array((int) session('roleId'), self::ROLES, true), 403);
    }
}
