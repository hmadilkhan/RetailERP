<div class="space-y-6">
    @php
        $labelClass = 'text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $inputClass = 'mt-2 h-10 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $isOn = $selected && $selected->enabled;
    @endphp

    @if (session()->has('ai_message'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800"
             x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" x-transition.opacity>
            {{ session('ai_message') }}
        </div>
    @endif

    @if (!$ready)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-semibold text-amber-800">
            Database update pending: run the AI assistant migration first.
        </div>
    @elseif (!$configured)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-semibold text-amber-800">
            ANTHROPIC_API_KEY is not set in .env, so the assistant stays hidden everywhere even where it is turned on.
        </div>
    @endif

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">AI Sales Assistant</h2>
            <p class="mt-0.5 text-sm text-erp-mute">Turn on the sales chat for a company. Admin / Sub-Admin can use it at once and can give it to other users.</p>
        </div>

        <div class="grid gap-4 p-5 md:grid-cols-4">
            <label class="block md:col-span-2">
                <span class="{{ $labelClass }}">Company</span>
                <select wire:model.live="companyId" class="{{ $inputClass }}">
                    <option value="">Select company</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->company_id }}">{{ $company->name }} (#{{ $company->company_id }})</option>
                    @endforeach
                </select>
                @error('companyId') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="{{ $labelClass }}">Sales date basis</span>
                <select wire:model="dateBasis" class="{{ $inputClass }}">
                    <option value="receipt">Receipt date</option>
                    <option value="opening">Shift (opening) date</option>
                </select>
                @error('dateBasis') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="{{ $labelClass }}">Daily limit (messages)</span>
                <input type="number" min="1" wire:model="dailyCalls" placeholder="{{ $defaultDaily }}" class="{{ $inputClass }}">
                @error('dailyCalls') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block md:col-span-4">
                <span class="{{ $labelClass }}">Count as sales</span>
                <select wire:model="saleRule" class="{{ $inputClass }}">
                    <option value="auto">Auto (from the company's orders)</option>
                    <option value="delivered">Delivered orders only (laundry, delivery on credit)</option>
                    <option value="booked">All orders except void / cancelled (orders are never marked Delivered)</option>
                </select>
                @if ($detected)
                    <span class="mt-1 block text-xs text-erp-mute">
                        Last 60 days: {{ number_format($detected['open']) }} orders not marked Delivered, {{ number_format($detected['paid']) }} of them fully paid
                        → auto counts <b>{{ $detected['rule'] === 'booked' ? 'all orders' : 'delivered orders only' }}</b>.
                    </span>
                @endif
                @error('saleRule') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block md:col-span-4">
                <span class="{{ $labelClass }}">About the business</span>
                <textarea wire:model="businessNote" rows="2" maxlength="500"
                          placeholder="e.g. Laundry and dry cleaning: products are cleaning services, orders are delivered a few days after booking."
                          class="mt-2 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp"></textarea>
                <span class="mt-1 block text-xs text-erp-mute">The assistant reads this so its advice fits the business. Empty = it only knows the package (retail / restaurant).</span>
                @error('businessNote') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-erp-line px-5 py-4">
            @if ($companyId !== '' && $ready)
                @if ($isOn)
                    <button type="button" wire:click="saveSettings" class="h-10 rounded-lg border border-erp-line bg-white px-5 text-sm font-bold text-erp-text transition hover:bg-slate-50">Save</button>
                    <button type="button" wire:click="disable" wire:confirm="Turn off the AI Assistant for this company? Chats are kept."
                            class="h-10 rounded-lg border border-rose-200 bg-rose-50 px-5 text-sm font-bold text-rose-700 transition hover:bg-rose-100">Turn Off</button>
                @else
                    <button type="button" wire:click="enable" wire:loading.attr="disabled"
                            class="h-10 rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark disabled:opacity-60">Enable AI Assistant</button>
                @endif
            @endif
            <span class="text-xs text-erp-mute">Receipt date = date on the sale (accounting uses it). Shift date = the till opening's date, as the older sales reports. The chat can switch per question.</span>
        </div>
    </div>

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">Companies</h2>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-erp-text">{{ $rows->where('setting.enabled', true)->count() }} on</span>
        </div>
        <div class="overflow-x-auto p-5">
            <table class="min-w-full text-sm">
                <thead class="text-left"><tr>
                    <th class="py-2 {{ $labelClass }}">Company</th>
                    <th class="py-2 {{ $labelClass }}">Status</th>
                    <th class="py-2 {{ $labelClass }}">Date basis</th>
                    <th class="py-2 text-right {{ $labelClass }}">Today / limit</th>
                    <th class="py-2 text-right {{ $labelClass }}">Chats</th>
                </tr></thead>
                <tbody class="divide-y divide-erp-line">
                    @forelse ($rows as $row)
                        <tr>
                            <td class="py-2 font-semibold text-erp-ink">{{ $row['name'] }} <span class="font-normal text-erp-mute">#{{ $row['setting']->company_id }}</span></td>
                            <td class="py-2 {{ $row['setting']->enabled ? 'font-bold text-emerald-700' : 'text-slate-500' }}">{{ $row['setting']->enabled ? 'On' : 'Off' }}</td>
                            <td class="py-2 text-erp-text">{{ $row['setting']->date_basis === 'opening' ? 'Shift date' : 'Receipt date' }}</td>
                            <td class="py-2 text-right text-erp-text">{{ $row['today'] }} / {{ $row['setting']->dailyCalls() }}</td>
                            <td class="py-2 text-right text-erp-text">{{ $row['chats'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-3 text-erp-mute">No company has the AI Assistant yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
