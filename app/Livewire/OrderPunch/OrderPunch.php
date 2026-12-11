<?php

namespace App\Livewire\OrderPunch;

use App\Models\OrderPunchSetting;
use App\Services\OrderPunch\OrderPunchAvailability;
use App\Services\OrderPunch\OrderPunchService;
use App\Services\OrderPunch\OrderPunchShiftService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use RuntimeException;
use Throwable;

// Order Punch: ERP se seedha order — customer, items, discount, status (Pending / Delivered). Sirf jis company pe on ho.
// Terminal / sales person nahi: har user ka apna web terminal + shift (Open Shift / Close Shift), POS cashier jaisa.
// Branch / Order type / Status company-wise optional (Order Punch Setup); chhupe hon to session branch, Take Away, Delivered.
class OrderPunch extends Component
{
    public $branchId = '';
    public $orderModeId = '';
    public $paymentId = '1';
    public $status = '4';

    public $openingCash = '';
    public $closingCash = '';
    public $showClose = false;
    /** Abhi band hua shift (hisaab dikhane ke liye) */
    public $closedShift = null;

    public $customerId = '';
    public $customerName = '';
    public $customerSearch = '';
    public $showNewCustomer = false;
    public $newName = '';
    public $newMobile = '';

    public $productSearch = '';
    /** @var array<int, array{product_id:int, name:string, code:string, price:float|string, qty:float|string, note:string, stock:float}> */
    public $items = [];

    /** Customer Credit pe abhi liya advance aur us ki payment type (default Card) */
    public $advanceAmount = '';
    public $advancePaymentId = '2';

    public $discountType = 'amount';
    public $discountValue = '';
    public $taxId = '';

    public $lastOrderId = null;
    public $lastOrderTotal = null;
    public $lastOrderStatus = null;
    public $lastOrderDue = null;

    /** Is request ke liye company ke field options (public nahi: browser se badle na ja saken) */
    private ?array $fieldOptions = null;

    public function mount(): void
    {
        abort_unless(OrderPunchAvailability::enabledFor($this->companyId()), 404);

        $branches = $this->branches();
        $own = $branches->firstWhere('branch_id', (int) session('branch'));
        $this->branchId = (string) ($own->branch_id ?? $branches->first()->branch_id ?? '');

        $this->orderModeId = $this->defaultOrderModeId();
        $this->applyDefaults();

        $this->useWalkIn();
    }

    private function options(): array
    {
        return $this->fieldOptions ??= OrderPunchSetting::fieldOptions($this->companyId());
    }

    private function defaultBranchId(): string
    {
        $branches = $this->branches();
        $own = $branches->firstWhere('branch_id', (int) session('branch'));

        return (string) ($own->branch_id ?? $branches->first()->branch_id ?? '');
    }

    private function defaultOrderModeId(): string
    {
        $modes = $this->service()->orderModes();

        return (string) ($modes->firstWhere('order_mode_id', OrderPunchService::TAKEAWAY_MODE)->order_mode_id ?? $modes->first()->order_mode_id ?? '');
    }

    /** Jo field form me nahi, us ki value hamesha default (browser se bheji value nahi maani jati) */
    private function applyDefaults(): void
    {
        $options = $this->options();
        if (!$options['show_branch']) {
            $default = $this->defaultBranchId();
            if ((string) $this->branchId !== $default) {
                $this->branchId = $default;
                $this->updatedBranchId();
            }
        }
        if (!$options['show_order_type']) {
            $this->orderModeId = $this->defaultOrderModeId();
        }
        if (!$options['show_status']) {
            $this->status = (string) array_search('Delivered', OrderPunchService::STATUSES, true);
        }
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

    private function shifts(): OrderPunchShiftService
    {
        return app(OrderPunchShiftService::class);
    }

    private function currentShift(): ?object
    {
        return $this->branchId ? $this->shifts()->current($this->companyId(), (int) $this->branchId, $this->userId()) : null;
    }

    /** Branch is user ki ho (dropdown se chhed-chhaad na ho) */
    private function branchAllowed(): bool
    {
        return $this->branches()->contains('branch_id', (int) $this->branchId);
    }

    public function openShift(): void
    {
        $this->resetErrorBag();
        $this->applyDefaults();
        if (!$this->branchAllowed()) {
            $this->addError('shift', 'Please select a branch.');
            return;
        }

        try {
            $this->shifts()->open($this->companyId(), (int) $this->branchId, $this->userId(), $this->openingCash === '' ? null : $this->openingCash);
        } catch (RuntimeException $e) {
            $this->addError('shift', $e->getMessage());
            return;
        }

        $this->reset('openingCash', 'closedShift', 'lastOrderId');
    }

    public function closeShift(): void
    {
        $this->resetErrorBag();
        $shift = $this->currentShift();
        if (!$shift) {
            $this->showClose = false;
            return;
        }

        try {
            $summary = $this->shifts()->summary((int) $shift->opening_id);
            $this->shifts()->close($this->companyId(), (int) $this->branchId, $this->userId(), (int) $shift->opening_id, $this->closingCash === '' ? null : $this->closingCash);
        } catch (RuntimeException $e) {
            $this->addError('shift', $e->getMessage());
            return;
        }

        $this->closedShift = $summary + ['opening_id' => (int) $shift->opening_id, 'closing' => (float) $this->closingCash];
        $this->reset('closingCash', 'showClose', 'items', 'lastOrderId');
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
        $this->reset('showClose', 'closingCash', 'closedShift');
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
        $this->applyDefaults();

        try {
            $orderId = $this->service()->place([
                'company_id' => $this->companyId(),
                'user_id' => $this->userId(),
                'allowed_branch_ids' => $this->branches()->pluck('branch_id')->all(),
                'branch_id' => $this->branchId,
                'order_mode_id' => $this->orderModeId,
                'payment_id' => $this->paymentId,
                'customer_id' => $this->customerId,
                'status' => $this->status,
                'items' => $this->items,
                'discount_type' => $this->discountType,
                'discount_value' => $this->discountValue,
                'tax_id' => $this->taxId,
                'advance_amount' => $this->advanceAmount,
                'advance_payment_id' => $this->advancePaymentId,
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
        $this->lastOrderDue = $this->isCredit() ? max(0, round($this->lastOrderTotal - (float) $this->advanceAmount, 2)) : null;
        $this->lastOrderStatus = OrderPunchService::STATUSES[(int) $this->status] ?? '';

        $this->reset('items', 'discountType', 'discountValue', 'taxId', 'productSearch', 'advanceAmount', 'advancePaymentId');
        $this->useWalkIn();
    }

    private function isCredit(): bool
    {
        return (int) $this->paymentId === OrderPunchService::CREDIT_PAYMENT;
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
        $this->applyDefaults();
        $options = $this->options();
        $branchId = (int) $this->branchId;
        $shift = $this->currentShift();

        $branches = $this->branches();

        return view('livewire.order-punch.order-punch', [
            'branches' => $branches,
            'branchName' => $branches->firstWhere('branch_id', $branchId)->branch_name ?? '',
            'shift' => $shift,
            'shiftSummary' => $shift && $this->showClose ? $this->shifts()->summary((int) $shift->opening_id) : null,
            'orderModes' => $this->service()->orderModes(),
            'payments' => $this->service()->payments(),
            'advancePayments' => $this->service()->payments()->where('payment_id', '!=', OrderPunchService::CREDIT_PAYMENT)->values(),
            'taxes' => $this->service()->taxes($this->companyId()),
            'statuses' => OrderPunchService::STATUSES,
            'customerResults' => strlen(trim((string) $this->customerSearch)) >= 1
                ? $this->service()->searchCustomers($this->companyId(), (string) $this->customerSearch) : collect(),
            'productResults' => strlen(trim((string) $this->productSearch)) >= 1
                ? $this->service()->searchProducts($this->companyId(), $branchId, (string) $this->productSearch) : collect(),
            'totals' => $this->totals(),
            'isCredit' => $this->isCredit(),
            'options' => $options,
        ])->layout('layouts.master-tailwind', [
            'title' => 'Order Punch',
            'subtitle' => $options['show_status']
                ? 'Punch an order for a customer: add items, choose Pending or Delivered, and place it.'
                : 'Punch an order for a customer: add items and place it.',
        ]);
    }
}
