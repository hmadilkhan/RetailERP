<?php

namespace App\Livewire\OrderPunch;

use App\Services\OrderPunch\OrderPunchAvailability;
use App\Services\OrderPunch\OrderPunchService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use RuntimeException;
use Throwable;

// Order Punch: ERP se seedha order — customer, items, discount, status (Pending / Delivered). Sirf jis company pe on ho.
class OrderPunch extends Component
{
    public $branchId = '';
    public $terminalId = '';
    public $orderModeId = '';
    public $paymentId = '1';
    public $salespersonId = '';
    public $status = '1';

    public $customerId = '';
    public $customerName = '';
    public $customerSearch = '';
    public $showNewCustomer = false;
    public $newName = '';
    public $newMobile = '';

    public $productSearch = '';
    /** @var array<int, array{product_id:int, name:string, code:string, price:float|string, qty:float|string, note:string, stock:float}> */
    public $items = [];

    public $discountType = 'amount';
    public $discountValue = '';
    public $taxId = '';

    public $lastOrderId = null;
    public $lastOrderTotal = null;
    public $lastOrderStatus = null;

    public function mount(): void
    {
        abort_unless(OrderPunchAvailability::enabledFor($this->companyId()), 404);

        $branches = $this->branches();
        $own = $branches->firstWhere('branch_id', (int) session('branch'));
        $this->branchId = (string) ($own->branch_id ?? $branches->first()->branch_id ?? '');
        $this->pickTerminal();

        $modes = $this->service()->orderModes();
        $this->orderModeId = (string) ($modes->firstWhere('order_mode_id', 1)->order_mode_id ?? $modes->first()->order_mode_id ?? '');

        $this->useWalkIn();
    }

    private function service(): OrderPunchService
    {
        return app(OrderPunchService::class);
    }

    private function companyId(): int
    {
        return (int) session('company_id');
    }

    private function userId(): int
    {
        return (int) (auth()->id() ?? session('userid'));
    }

    private function branches()
    {
        return $this->service()->branches($this->companyId(), (int) session('roleId'), $this->userId(), session('branch'));
    }

    private function pickTerminal(): void
    {
        $terminals = $this->branchId ? $this->service()->terminals((int) $this->branchId) : collect();
        $this->terminalId = $terminals->count() === 1 ? (string) $terminals->first()->terminal_id : '';
        $this->salespersonId = '';
    }

    private function useWalkIn(): void
    {
        $walkIn = $this->service()->walkInCustomer($this->companyId());
        $this->customerId = $walkIn ? (string) $walkIn->id : '';
        $this->customerName = $walkIn->name ?? '';
        $this->customerSearch = '';
    }

    public function updatedBranchId(): void
    {
        $this->pickTerminal();
        // Stock branch ke hisaab se dikhta hai
        foreach ($this->items as $i => $item) {
            $this->items[$i]['stock'] = (float) DB::table('inventory_stock')->where('product_id', $item['product_id'])->where('branch_id', (int) $this->branchId)->sum('balance');
        }
    }

    public function selectCustomer(int $id): void
    {
        $customer = $this->service()->findCustomer($this->companyId(), $id);
        if ($customer) {
            $this->customerId = (string) $customer->id;
            $this->customerName = $customer->name . ($customer->mobile ? ' · ' . $customer->mobile : '');
        }
        $this->customerSearch = '';
    }

    public function clearCustomer(): void
    {
        $this->useWalkIn();
    }

    public function createCustomer(): void
    {
        $this->resetErrorBag();
        $this->validate([
            'newName' => 'required|string|max:100',
            'newMobile' => ['nullable', 'regex:/^[0-9+\- ]{7,15}$/'],
        ], [], ['newName' => 'name', 'newMobile' => 'mobile']);

        try {
            $customer = $this->service()->createCustomer($this->companyId(), (int) $this->branchId, $this->userId(), $this->newName, (string) $this->newMobile);
        } catch (RuntimeException $e) {
            $this->addError('newName', $e->getMessage());
            return;
        }

        $this->customerId = (string) $customer->id;
        $this->customerName = $customer->name . ($customer->mobile ? ' · ' . $customer->mobile : '');
        $this->reset('showNewCustomer', 'newName', 'newMobile', 'customerSearch');
    }

    public function addProduct(int $productId): void
    {
        $product = $this->service()->product($this->companyId(), $productId);
        if (!$product) {
            return;
        }

        foreach ($this->items as $i => $item) {
            if ((int) $item['product_id'] === $productId) {
                $this->items[$i]['qty'] = (float) $item['qty'] + 1;
                $this->productSearch = '';
                return;
            }
        }

        $this->items[] = [
            'product_id' => (int) $product->id,
            'name' => $product->product_name,
            'code' => (string) $product->item_code,
            'price' => (float) $product->retail_price,
            'qty' => 1,
            'note' => '',
            'stock' => (float) DB::table('inventory_stock')->where('product_id', $product->id)->where('branch_id', (int) $this->branchId)->sum('balance'),
        ];
        $this->productSearch = '';
    }

    /** Barcode / item code likh kar Enter: pehla result */
    public function addFirstProduct(): void
    {
        $first = $this->service()->searchProducts($this->companyId(), (int) $this->branchId, (string) $this->productSearch)->first();
        if ($first) {
            $this->addProduct((int) $first->id);
        }
    }

    public function changeQty(int $index, int $step): void
    {
        if (!isset($this->items[$index])) {
            return;
        }
        $qty = (float) $this->items[$index]['qty'] + $step;
        if ($qty <= 0) {
            $this->removeItem($index);
            return;
        }
        $this->items[$index]['qty'] = $qty;
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function place(): void
    {
        $this->resetErrorBag();

        try {
            $orderId = $this->service()->place([
                'company_id' => $this->companyId(),
                'user_id' => $this->userId(),
                'allowed_branch_ids' => $this->branches()->pluck('branch_id')->all(),
                'branch_id' => $this->branchId,
                'terminal_id' => $this->terminalId,
                'order_mode_id' => $this->orderModeId,
                'payment_id' => $this->paymentId,
                'sales_person_id' => $this->salespersonId,
                'customer_id' => $this->customerId,
                'status' => $this->status,
                'items' => $this->items,
                'discount_type' => $this->discountType,
                'discount_value' => $this->discountValue,
                'tax_id' => $this->taxId,
            ]);
        } catch (RuntimeException $e) {
            $this->addError('order', $e->getMessage());
            return;
        } catch (Throwable $e) {
            report($e);
            $this->addError('order', 'The order could not be saved. Please try again.');
            return;
        }

        $this->lastOrderId = $orderId;
        $this->lastOrderTotal = $this->totals()['total'];
        $this->lastOrderStatus = OrderPunchService::STATUSES[(int) $this->status] ?? '';

        $this->reset('items', 'discountType', 'discountValue', 'taxId', 'productSearch', 'salespersonId');
        $this->useWalkIn();
    }

    private function taxRate(): float
    {
        if ($this->taxId === '' || $this->taxId === null) {
            return 0.0;
        }

        return (float) ($this->service()->taxes($this->companyId())->firstWhere('id', (int) $this->taxId)->value ?? 0);
    }

    private function totals(): array
    {
        return OrderPunchService::totals($this->items, $this->discountType, $this->discountValue, $this->taxRate());
    }

    public function render()
    {
        $branchId = (int) $this->branchId;

        return view('livewire.order-punch.order-punch', [
            'branches' => $this->branches(),
            'terminals' => $branchId ? $this->service()->terminals($branchId) : collect(),
            'salesPersons' => $branchId ? $this->service()->salesPersons($branchId) : collect(),
            'orderModes' => $this->service()->orderModes(),
            'payments' => $this->service()->payments(),
            'taxes' => $this->service()->taxes($this->companyId()),
            'statuses' => OrderPunchService::STATUSES,
            'customerResults' => strlen(trim((string) $this->customerSearch)) >= 1
                ? $this->service()->searchCustomers($this->companyId(), (string) $this->customerSearch) : collect(),
            'productResults' => strlen(trim((string) $this->productSearch)) >= 1
                ? $this->service()->searchProducts($this->companyId(), $branchId, (string) $this->productSearch) : collect(),
            'totals' => $this->totals(),
            'isCredit' => (int) $this->paymentId === OrderPunchService::CREDIT_PAYMENT,
        ])->layout('layouts.master-tailwind', [
            'title' => 'Order Punch',
            'subtitle' => 'Punch an order for a customer: add items, choose Pending or Delivered, and place it.',
        ]);
    }
}
