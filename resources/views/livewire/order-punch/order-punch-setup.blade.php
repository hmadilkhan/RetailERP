<div class="space-y-6">
    @php
        $labelClass = 'text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $inputClass = 'mt-2 h-10 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
    @endphp

    @if (session()->has('punch_message'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">
            {{ session('punch_message') }}
        </div>
    @endif

    @if (!$ready)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-5 py-4 text-sm font-semibold text-amber-800">
            Database update pending: run the Order Punch migration first.
        </div>
    @endif

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">Order Punch</h2>
            <p class="mt-0.5 text-sm text-erp-mute">A simple screen to punch orders from the ERP (Pending or Delivered). It shows only for the companies turned on here; inside the company, Roles decide who sees it.</p>
        </div>

        <div class="grid gap-4 p-5 md:grid-cols-3">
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

            <div class="flex items-end gap-2">
                @if ($companyId !== '' && $ready)
                    @if ($selectedOn)
                        <button type="button" wire:click="disable" wire:confirm="Turn off Order Punch for this company?"
                                class="h-10 rounded-lg border border-rose-200 bg-rose-50 px-5 text-sm font-bold text-rose-700 transition hover:bg-rose-100">Turn Off</button>
                    @else
                        <button type="button" wire:click="enable" wire:loading.attr="disabled"
                                class="h-10 rounded-lg border border-erp bg-erp px-5 text-sm font-bold text-white transition hover:bg-erp-dark disabled:opacity-60">Turn On</button>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">Companies with Order Punch</h2>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-erp-text">{{ $rows->count() }} on</span>
        </div>
        <div class="overflow-x-auto p-5">
            <table class="min-w-full text-sm">
                <thead class="text-left"><tr>
                    <th class="py-2 {{ $labelClass }}">Company</th>
                    <th class="py-2 {{ $labelClass }}">Turned on</th>
                    @foreach ($fieldOptions as $label)
                        <th class="py-2 text-center {{ $labelClass }}">{{ $label }}</th>
                    @endforeach
                    <th class="py-2 text-right {{ $labelClass }}"></th>
                </tr></thead>
                <tbody class="divide-y divide-erp-line">
                    @forelse ($rows as $row)
                        <tr wire:key="op-{{ $row['setting']->company_id }}">
                            <td class="py-2 font-semibold text-erp-ink">{{ $row['name'] }} <span class="font-normal text-erp-mute">#{{ $row['setting']->company_id }}</span></td>
                            <td class="py-2 text-erp-text">{{ optional($row['setting']->enabled_at)->format('d M Y') }}</td>
                            @foreach ($fieldOptions as $key => $label)
                                @php $on = (bool) $row['setting']->getAttribute($key); @endphp
                                <td class="py-2 text-center">
                                    <button type="button" wire:click="toggleOption({{ $row['setting']->company_id }}, '{{ $key }}')"
                                            title="{{ $on ? 'Shown in the form: click to hide' : 'Hidden: click to show in the form' }}"
                                            class="rounded-full px-2.5 py-1 text-xs font-bold {{ $on ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-erp-mute ring-1 ring-erp-line' }}">
                                        {{ $on ? 'Shown' : 'Hidden' }}
                                    </button>
                                </td>
                            @endforeach
                            <td class="py-2 text-right">
                                <button type="button" wire:click="disable({{ $row['setting']->company_id }})" wire:confirm="Turn off Order Punch for {{ $row['name'] }}?"
                                        class="text-xs font-bold text-rose-600 hover:text-rose-800">Turn off</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 3 + count($fieldOptions) }}" class="py-3 text-erp-mute">No company has Order Punch yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($fieldOptions)
                <p class="mt-3 text-xs text-erp-mute">Hidden fields use defaults: Branch = the user's login branch, Order type = Take Away, Status = Delivered.</p>
            @endif
        </div>
    </div>
</div>
