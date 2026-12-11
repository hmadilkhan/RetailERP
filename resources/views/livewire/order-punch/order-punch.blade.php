{{-- pb-24: neeche kone ka AI Assistant button Place Order ke upar na aaye --}}
<div class="space-y-5 pb-24">
    @php
        $labelClass = 'block text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $inputClass = 'mt-1.5 h-10 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $money = fn ($v) => number_format((float) $v, 2);
    @endphp

    @if ($lastOrderId)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-4">
            <div class="text-sm font-semibold text-emerald-800">
                Order #{{ $lastOrderId }} saved as <span class="font-bold">{{ $lastOrderStatus }}</span> · Total {{ $money($lastOrderTotal) }}
                @if ($lastOrderDue !== null) · Balance due {{ $money($lastOrderDue) }} @endif
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ url('order-detail/' . $lastOrderId) }}" target="_blank" class="h-9 rounded-lg border border-emerald-300 bg-white px-4 text-sm font-bold leading-9 text-emerald-800 hover:bg-emerald-100">View order</a>
                <button type="button" wire:click="$set('lastOrderId', null)" class="h-9 px-2 text-sm font-bold text-emerald-700 hover:text-emerald-900">Dismiss</button>
            </div>
        </div>
    @endif

    @if ($closedShift)
        <div class="rounded-lg border border-erp-line bg-white px-5 py-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-bold text-erp-ink">Shift #{{ $closedShift['opening_id'] }} closed</h2>
                <button type="button" wire:click="$set('closedShift', null)" class="text-sm font-bold text-erp-mute hover:text-erp-ink">Dismiss</button>
            </div>
            @php $cols = 6 + ($closedShift['advanceCash'] > 0 ? 1 : 0) + ($closedShift['advanceOther'] > 0 ? 1 : 0); @endphp
            <div class="mt-3 grid gap-3 text-sm sm:grid-cols-3 {{ ['lg:grid-cols-6', 'lg:grid-cols-7', 'lg:grid-cols-8'][$cols - 6] }}">
                <div><div class="{{ $labelClass }}">Orders</div><div class="mt-1 font-bold text-erp-ink">{{ $closedShift['orders'] }}</div></div>
                <div><div class="{{ $labelClass }}">Total</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['total']) }}</div></div>
                <div><div class="{{ $labelClass }}">Opening cash</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['opening']) }}</div></div>
                <div><div class="{{ $labelClass }}">Cash sales</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['cash']) }}</div></div>
                @if ($closedShift['advanceCash'] > 0)
                    <div><div class="{{ $labelClass }}">Advance (cash)</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['advanceCash']) }}</div></div>
                @endif
                @if ($closedShift['advanceOther'] > 0)
                    <div><div class="{{ $labelClass }}">Advance (non-cash)</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['advanceOther']) }}</div></div>
                @endif
                <div><div class="{{ $labelClass }}">Expected cash</div><div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['expectedCash']) }}</div></div>
                <div>
                    <div class="{{ $labelClass }}">Cash in hand</div>
                    @php $diff = round($closedShift['closing'] - $closedShift['expectedCash'], 2); @endphp
                    <div class="mt-1 font-bold text-erp-ink">{{ $money($closedShift['closing']) }}
                        @if ($diff != 0)
                            <span class="ml-1 text-xs font-bold {{ $diff < 0 ? 'text-rose-600' : 'text-amber-700' }}">({{ $diff < 0 ? 'short' : 'over' }} {{ $money(abs($diff)) }})</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (!$shift)
        <section class="mx-auto max-w-md rounded-lg border border-erp-line bg-white shadow-sm">
            <div class="border-b border-erp-line px-5 py-4">
                <h2 class="text-base font-bold text-erp-ink">Open your shift</h2>
                <p class="mt-0.5 text-sm text-erp-mute">Orders are punched into your own shift, like a till on the POS. Close it at the end of the day.</p>
            </div>
            <div class="space-y-4 p-5">
                @if ($options['show_branch'] && $branches->count() > 1)
                    <label class="block">
                        <span class="{{ $labelClass }}">Branch</span>
                        <select wire:model.live="branchId" class="{{ $inputClass }}">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->branch_id }}">{{ $branch->branch_name }}</option>
                            @endforeach
                        </select>
                    </label>
                @elseif ($branchName)
                    <p class="text-sm text-erp-text">Branch: <span class="font-bold text-erp-ink">{{ $branchName }}</span></p>
                @endif
                <label class="block">
                    <span class="{{ $labelClass }}">Opening cash</span>
                    <input type="number" step="any" min="0" wire:model="openingCash" wire:keydown.enter="openShift" placeholder="0" class="{{ $inputClass }}">
                </label>
                @error('shift')
                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">{{ $message }}</div>
                @enderror
                <button type="button" wire:click="openShift" wire:loading.attr="disabled" wire:target="openShift"
                        class="h-11 w-full rounded-lg border border-erp bg-erp text-sm font-bold text-white transition hover:bg-erp-dark disabled:opacity-60">Open Shift</button>
            </div>
        </section>
    @else
    @php $oldShift = $shift->date !== date('Y-m-d'); @endphp
    <div class="rounded-lg border {{ $oldShift ? 'border-amber-200 bg-amber-50' : 'border-erp-line bg-white' }} px-5 py-3 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm text-erp-text">
                <span class="font-bold text-erp-ink">Shift #{{ $shift->opening_id }}</span>
                @if ($branchName) · {{ $branchName }} @endif
                · open since {{ \Carbon\Carbon::parse($shift->date . ' ' . $shift->time)->format('d M, h:i A') }}
                · opening cash {{ $money($shift->balance) }}
                @if ($oldShift)
                    <span class="ml-1 font-bold text-amber-800">This shift is from an earlier day. Close it and open a new one.</span>
                @endif
            </div>
            @if (!$showClose)
                <button type="button" wire:click="$set('showClose', true)" class="h-9 rounded-lg border border-erp-line bg-white px-4 text-sm font-bold text-erp-text hover:bg-erp-soft">Close Shift</button>
            @endif
        </div>

        @if ($showClose && $shiftSummary)
            @php $cols = 4 + ($shiftSummary['advanceCash'] > 0 ? 1 : 0) + ($shiftSummary['advanceOther'] > 0 ? 1 : 0); @endphp
            <div class="mt-3 grid gap-3 border-t border-erp-line pt-3 text-sm sm:grid-cols-3 {{ ['lg:grid-cols-4', 'lg:grid-cols-5', 'lg:grid-cols-6'][$cols - 4] }}">
                <div><div class="{{ $labelClass }}">Orders</div><div class="mt-1 font-bold text-erp-ink">{{ $shiftSummary['orders'] }}</div></div>
                <div><div class="{{ $labelClass }}">Total</div><div class="mt-1 font-bold text-erp-ink">{{ $money($shiftSummary['total']) }}</div></div>
                <div><div class="{{ $labelClass }}">Cash sales</div><div class="mt-1 font-bold text-erp-ink">{{ $money($shiftSummary['cash']) }}</div></div>
                @if ($shiftSummary['advanceCash'] > 0)
                    <div><div class="{{ $labelClass }}">Advance (cash)</div><div class="mt-1 font-bold text-erp-ink">{{ $money($shiftSummary['advanceCash']) }}</div></div>
                @endif
                @if ($shiftSummary['advanceOther'] > 0)
                    <div><div class="{{ $labelClass }}">Advance (non-cash)</div><div class="mt-1 font-bold text-erp-ink">{{ $money($shiftSummary['advanceOther']) }}</div></div>
                @endif
                <div><div class="{{ $labelClass }}">Expected cash</div><div class="mt-1 font-bold text-erp-ink">{{ $money($shiftSummary['expectedCash']) }}</div></div>
            </div>
            <div class="mt-3 flex flex-wrap items-end gap-3">
                <label class="block w-48">
                    <span class="{{ $labelClass }}">Cash in hand</span>
                    <input type="number" step="any" min="0" wire:model="closingCash" placeholder="{{ $shiftSummary['expectedCash'] }}"
                           class="mt-1 h-9 w-full rounded-md border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                </label>
                <div class="flex items-end gap-2">
                    <button type="button" wire:click="closeShift" wire:confirm="Close this shift? New orders will need a new shift."
                            class="h-9 whitespace-nowrap rounded-lg border border-rose-200 bg-rose-50 px-4 text-sm font-bold text-rose-700 hover:bg-rose-100">Close Shift</button>
                    <button type="button" wire:click="$set('showClose', false)" class="h-9 px-2 text-sm font-bold text-erp-mute hover:text-erp-ink">Cancel</button>
                </div>
            </div>
            @error('shift')
                <div class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">{{ $message }}</div>
            @enderror
        @endif
    </div>

    <div class="grid gap-5 xl:grid-cols-3">
        {{-- Items --}}
        <section class="rounded-lg border border-erp-line bg-white shadow-sm xl:col-span-2">
            <div class="border-b border-erp-line px-5 py-4">
                <h2 class="text-base font-bold text-erp-ink">Items</h2>
                <p class="mt-0.5 text-sm text-erp-mute">Search by name or item code (or scan a barcode and press Enter). Change qty, price or add a note in the list.</p>
            </div>

            <div class="p-5">
                <div class="relative">
                    <input type="text" wire:model.live.debounce.300ms="productSearch" wire:keydown.enter.prevent="addFirstProduct"
                           autocomplete="off" placeholder="Search product…" class="h-11 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                    @if ($productResults->isNotEmpty())
                        <div class="absolute z-30 mt-1 max-h-80 w-full overflow-y-auto rounded-lg border border-erp-line bg-white shadow-menu">
                            @foreach ($productResults as $product)
                                <button type="button" wire:key="p-{{ $product->id }}" wire:click="addProduct({{ $product->id }})"
                                        class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-erp-soft">
                                    <span>
                                        <span class="font-semibold text-erp-ink">{{ $product->product_name }}</span>
                                        <span class="ml-1 text-xs text-erp-mute">{{ $product->item_code }}</span>
                                    </span>
                                    <span class="shrink-0 text-right text-xs">
                                        <span class="block font-bold text-erp-text">{{ $money($product->retail_price) }}</span>
                                        <span class="block {{ (float) $product->stock > 0 ? 'text-emerald-700' : 'text-rose-600' }}">Stock {{ (float) $product->stock }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @elseif (trim($productSearch) !== '')
                        <div class="absolute z-30 mt-1 w-full rounded-lg border border-erp-line bg-white px-4 py-3 text-sm text-erp-mute shadow-menu">No product found.</div>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-erp-line text-sm">
                    <thead class="bg-erp-soft">
                        <tr class="text-left text-[11px] font-bold uppercase tracking-[0.12em] text-erp-mute">
                            <th class="px-4 py-3">Item</th>
                            <th class="px-3 py-3 w-28">Price</th>
                            <th class="px-3 py-3 w-36 text-center">Qty</th>
                            <th class="px-3 py-3 w-28 text-right">Total</th>
                            <th class="px-3 py-3 w-10"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-erp-line">
                        @forelse ($items as $i => $item)
                            <tr wire:key="item-{{ $item['product_id'] }}">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-erp-ink">{{ $item['name'] }}</div>
                                    <div class="text-xs text-erp-mute">
                                        {{ $item['code'] }} ·
                                        <span class="{{ $item['stock'] >= (float) $item['qty'] ? 'text-emerald-700' : 'text-rose-600' }}">Stock {{ (float) $item['stock'] }}</span>
                                    </div>
                                    <input type="text" wire:model.blur="items.{{ $i }}.note" maxlength="250" placeholder="Note (optional)"
                                           class="mt-1.5 h-8 w-full rounded-md border-erp-line text-xs shadow-sm focus:border-erp focus:ring-erp">
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <input type="number" step="any" min="0" wire:model.live.debounce.400ms="items.{{ $i }}.price"
                                           class="h-9 w-full rounded-md border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                                </td>
                                <td class="px-3 py-3 align-top">
                                    <div class="flex items-center justify-center gap-1">
                                        <button type="button" wire:click="changeQty({{ $i }}, -1)" class="h-9 w-9 rounded-md border border-erp-line text-base font-bold text-erp-text hover:bg-erp-soft">−</button>
                                        <input type="number" step="any" min="0" wire:model.live.debounce.400ms="items.{{ $i }}.qty"
                                               class="h-9 w-16 rounded-md border-erp-line text-center text-sm shadow-sm focus:border-erp focus:ring-erp">
                                        <button type="button" wire:click="changeQty({{ $i }}, 1)" class="h-9 w-9 rounded-md border border-erp-line text-base font-bold text-erp-text hover:bg-erp-soft">+</button>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right align-top font-semibold leading-9 text-erp-ink">{{ $money((float) $item['price'] * (float) $item['qty']) }}</td>
                                <td class="px-3 py-3 text-right align-top">
                                    <button type="button" wire:click="removeItem({{ $i }})" title="Remove" class="h-9 w-9 rounded-md text-lg font-bold text-rose-600 hover:bg-rose-50">×</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-sm text-erp-mute">No items yet. Search a product above to add it.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Order --}}
        <section class="h-fit rounded-lg border border-erp-line bg-white shadow-sm">
            <div class="border-b border-erp-line px-5 py-4">
                <h2 class="text-base font-bold text-erp-ink">Order</h2>
            </div>

            <div class="space-y-4 p-5">
                {{-- Customer --}}
                <div>
                    <span class="{{ $labelClass }}">Customer</span>
                    @if ($customerId)
                        <div class="mt-1.5 flex items-center justify-between rounded-lg border border-erp-line bg-erp-soft px-3 py-2 text-sm">
                            <span class="font-semibold text-erp-ink">{{ $customerName }}</span>
                            <button type="button" wire:click="clearCustomer" class="text-xs font-bold text-erp-mute hover:text-erp-ink">Reset</button>
                        </div>
                    @endif
                    <div class="relative">
                        <input type="text" wire:model.live.debounce.300ms="customerSearch" autocomplete="off" placeholder="Search name or mobile to change…" class="{{ $inputClass }}">
                        @if ($customerResults->isNotEmpty())
                            <div class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-erp-line bg-white shadow-menu">
                                @foreach ($customerResults as $customer)
                                    <button type="button" wire:key="c-{{ $customer->id }}" wire:click="selectCustomer({{ $customer->id }})"
                                            class="block w-full px-4 py-2 text-left text-sm hover:bg-erp-soft">
                                        <span class="font-semibold text-erp-ink">{{ $customer->name }}</span>
                                        <span class="text-xs text-erp-mute">{{ $customer->mobile }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif (trim($customerSearch) !== '')
                            <div class="absolute z-30 mt-1 w-full rounded-lg border border-erp-line bg-white px-4 py-3 text-sm text-erp-mute shadow-menu">No customer found.</div>
                        @endif
                    </div>

                    @if (!$showNewCustomer)
                        <button type="button" wire:click="$set('showNewCustomer', true)" class="mt-2 text-xs font-bold text-erp hover:text-erp-dark">+ New customer</button>
                    @else
                        <div class="mt-2 space-y-2 rounded-lg border border-erp-line p-3">
                            <input type="text" wire:model="newName" placeholder="Name" class="h-9 w-full rounded-md border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            <input type="text" wire:model="newMobile" placeholder="Mobile (optional)" class="h-9 w-full rounded-md border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            @error('newName') <span class="block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
                            @error('newMobile') <span class="block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
                            <div class="flex gap-2">
                                <button type="button" wire:click="createCustomer" class="h-9 rounded-md border border-erp bg-erp px-4 text-sm font-bold text-white hover:bg-erp-dark">Add</button>
                                <button type="button" wire:click="$set('showNewCustomer', false)" class="h-9 px-3 text-sm font-bold text-erp-mute hover:text-erp-ink">Cancel</button>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Status (company ke liye on ho to; warna Delivered) --}}
                @if ($options['show_status'])
                <div>
                    <span class="{{ $labelClass }}">Status</span>
                    <div class="mt-1.5 grid grid-cols-2 gap-2">
                        @foreach ($statuses as $value => $label)
                            <label class="flex cursor-pointer items-center justify-center rounded-lg border px-3 py-2 text-sm font-bold
                                {{ (string) $status === (string) $value ? 'border-erp bg-erp text-white' : 'border-erp-line text-erp-text hover:bg-erp-soft' }}">
                                <input type="radio" wire:model.live="status" value="{{ $value }}" class="sr-only">{{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-erp-mute">
                        {{ (string) $status === '4' ? 'Delivered: counted as a sale now and stock is deducted.' : 'Pending: goes to the orders list; stock is not deducted.' }}
                    </p>
                </div>
                @endif

                <div class="grid grid-cols-2 gap-3">
                    @if ($options['show_branch'] && $branches->count() > 1)
                        <label class="col-span-2 block">
                            <span class="{{ $labelClass }}">Branch</span>
                            <select wire:model.live="branchId" class="{{ $inputClass }}">
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->branch_id }}">{{ $branch->branch_name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif


                    @if ($options['show_order_type'])
                        <label class="block">
                            <span class="{{ $labelClass }}">Order type</span>
                            <select wire:model="orderModeId" class="{{ $inputClass }}">
                                @foreach ($orderModes as $mode)
                                    <option value="{{ $mode->order_mode_id }}">{{ ucwords(strtolower($mode->order_mode)) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                    <label class="{{ $options['show_order_type'] ? '' : 'col-span-2' }} block">
                        <span class="{{ $labelClass }}">Payment</span>
                        <select wire:model.live="paymentId" class="{{ $inputClass }}">
                            @foreach ($payments as $payment)
                                <option value="{{ $payment->payment_id }}">{{ $payment->payment_mode }}</option>
                            @endforeach
                        </select>
                    </label>

                    @if ($isCredit)
                        {{-- Customer Credit: abhi kitna liya (advance) aur kis tarah; baaqi customer ke account me --}}
                        <label class="block">
                            <span class="{{ $labelClass }}">Advance received</span>
                            <input type="number" step="any" min="0" wire:model.live.debounce.400ms="advanceAmount" placeholder="0" class="{{ $inputClass }}">
                        </label>
                        <label class="block">
                            <span class="{{ $labelClass }}">Advance paid by</span>
                            <select wire:model.live="advancePaymentId" class="no-select2 {{ $inputClass }}">
                                @foreach ($advancePayments as $payment)
                                    <option value="{{ $payment->payment_id }}">{{ $payment->payment_mode }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif

                </div>

                {{-- Discount / tax --}}
                <div class="grid grid-cols-2 gap-3">
                    <div class="block">
                        <span class="{{ $labelClass }}">Discount</span>
                        <div class="mt-1.5 flex">
                            <input type="number" step="any" min="0" wire:model.live.debounce.400ms="discountValue" placeholder="0"
                                   class="h-10 w-full min-w-0 rounded-l-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp">
                            <select wire:model.live="discountType" class="no-select2 h-10 rounded-r-lg border-l-0 border-erp-line bg-erp-soft text-sm font-bold focus:border-erp focus:ring-erp">
                                <option value="amount">Rs</option>
                                <option value="percent">%</option>
                            </select>
                        </div>
                    </div>
                    @if ($taxes->isNotEmpty())
                        <label class="block">
                            <span class="{{ $labelClass }}">Tax</span>
                            {{-- no-select2: select2 ka box mt / h-10 nahi leta, Discount ke saath line se hat jata --}}
                            <select wire:model.live="taxId" class="no-select2 {{ $inputClass }}">
                                <option value="">No tax</option>
                                @foreach ($taxes as $tax)
                                    <option value="{{ $tax->id }}">{{ $tax->name }} {{ (float) $tax->value }}%</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </div>

                {{-- Totals --}}
                <div class="space-y-1.5 border-t border-erp-line pt-4 text-sm">
                    <div class="flex justify-between text-erp-text"><span>Sub total</span><span>{{ $money($totals['subTotal']) }}</span></div>
                    @if ($totals['discount'] > 0)
                        <div class="flex justify-between text-erp-text"><span>Discount</span><span>− {{ $money($totals['discount']) }}</span></div>
                    @endif
                    @if ($totals['tax'] > 0)
                        <div class="flex justify-between text-erp-text"><span>Tax</span><span>{{ $money($totals['tax']) }}</span></div>
                    @endif
                    <div class="flex justify-between pt-1 text-lg font-bold text-erp-ink"><span>Total</span><span>{{ $money($totals['total']) }}</span></div>
                    @if ($isCredit)
                        @php
                            $advance = min(max((float) $advanceAmount, 0), $totals['total']);
                            $advanceBy = $advancePayments->firstWhere('payment_id', (int) $advancePaymentId)->payment_mode ?? '';
                        @endphp
                        @if ($advance > 0)
                            <div class="flex justify-between text-erp-text"><span>Advance ({{ $advanceBy }})</span><span>− {{ $money($advance) }}</span></div>
                        @endif
                        <div class="flex justify-between font-bold text-amber-700"><span>Balance due</span><span>{{ $money($totals['total'] - $advance) }}</span></div>
                        <p class="text-xs text-amber-700">Customer Credit: the balance due goes to the customer's account.</p>
                    @endif
                </div>

                @error('order')
                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700">{{ $message }}</div>
                @enderror

                <button type="button" wire:click="place" wire:loading.attr="disabled" wire:target="place"
                        @if (empty($items)) disabled @endif
                        class="h-12 w-full rounded-lg border border-erp bg-erp text-base font-bold text-white transition hover:bg-erp-dark disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="place">Place Order</span>
                    <span wire:loading wire:target="place">Saving…</span>
                </button>
            </div>
        </section>
    </div>
    @endif
</div>
