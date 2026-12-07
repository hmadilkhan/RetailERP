<?php

namespace App\Livewire\Customers;

use App\Customer;
use App\Services\BranchService;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerList extends Component
{
    use WithPagination;

    public $id;
    public $name = '';
    public $contact = '';
    public $membership = '';
    public $branch = '';
    public $status = 1;
    public $pageNo = 10;

    public function applyFilter()
    {
        // Reset the pagination when filters change
        $this->resetPage();
    }

    public function clearFilters()
    {
        $this->reset(['name', 'contact', 'membership', 'branch']);
        $this->resetPage();
    }

    public function setStatus($status)
    {
        $this->status = (int) $status === 2 ? 2 : 1;
        $this->resetPage();
    }

    public function updatedPageNo()
    {
        $this->pageNo = in_array((int) $this->pageNo, [10, 25, 50, 100]) ? (int) $this->pageNo : 10;
        $this->resetPage();
    }

    #[Title("Customer List")]
    public function render(Customer $customer, BranchService $branchService)
    {
        $customers = $customer->getCustomersForLivewire($this->id, $this->name, $this->status, $this->pageNo, $this->branch, $this->contact, $this->membership);
        $branches = $branchService->getBranches();

        return view('livewire.customers.customer-list', compact('customers', 'branches'))
            ->layout('layouts.master-tailwind');
    }
}
