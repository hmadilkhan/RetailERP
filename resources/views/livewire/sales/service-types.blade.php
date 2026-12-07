<div class="space-y-6">
    @php
        $labelClass = 'text-[11px] font-bold uppercase tracking-[0.16em] text-erp-mute';
        $cellInput = 'h-9 w-full rounded-lg border-erp-line text-sm shadow-sm focus:border-erp focus:ring-erp';
        $btn = 'h-9 rounded-lg border border-erp-line bg-white px-3 text-sm font-bold text-erp-text transition hover:bg-slate-50';
        $btnPrimary = 'h-9 rounded-lg bg-erp px-4 text-sm font-bold text-white transition hover:opacity-90';
    @endphp

    @if (session()->has('st_message'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm font-semibold text-emerald-800"
             x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)" x-transition.opacity>{{ session('st_message') }}</div>
    @endif

    <div class="rounded-lg border border-erp-line bg-white shadow-sm">
        <div class="border-b border-erp-line px-5 py-4">
            <h2 class="text-base font-bold text-erp-ink">Service Types</h2>
            <p class="mt-0.5 text-sm text-erp-mute">Options the POS asks for on each order, such as Normal, Urgent or Stain. Only active types are shown on the POS. A type already used on orders cannot be deleted; make it inactive instead.</p>
        </div>

        <div class="grid gap-3 border-b border-erp-line p-5 md:grid-cols-4">
            <label class="block md:col-span-2"><span class="{{ $labelClass }}">Name</span>
                <input type="text" wire:model="newName" wire:keydown.enter="add" class="mt-1 {{ $cellInput }}" placeholder="e.g. Urgent, Stain, Express">
                @error('newName') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror</label>
            <label class="block"><span class="{{ $labelClass }}">Price</span>
                <input type="number" step="1" min="0" wire:model="newPrice" class="mt-1 {{ $cellInput }}">
                @error('newPrice') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror</label>
            <div class="flex items-end"><button type="button" wire:click="add" class="{{ $btnPrimary }}">Add</button></div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="border-b border-erp-line text-left {{ $labelClass }}">
                    <th class="px-5 py-3">Name</th>
                    <th class="px-3 py-3 text-right">Price</th>
                    <th class="px-3 py-3 text-right">Orders</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr></thead>
                <tbody>
                    @forelse ($types as $t)
                        @php $used = (int) ($usage[$t->id] ?? 0); @endphp
                        <tr class="border-b border-erp-line" wire:key="st-{{ $t->id }}">
                            @if ($editId === $t->id)
                                <td class="px-5 py-2">
                                    <input type="text" wire:model="editName" wire:keydown.enter="save" class="{{ $cellInput }}">
                                    @error('editName') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="1" min="0" wire:model="editPrice" class="{{ $cellInput }} text-right">
                                    @error('editPrice') <span class="mt-1 block text-xs font-semibold text-rose-600">{{ $message }}</span> @enderror
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ number_format($used) }}</td>
                                <td class="px-3 py-2">{{ (int) $t->status === 1 ? 'Active' : 'Inactive' }}</td>
                                <td class="px-5 py-2 text-right whitespace-nowrap">
                                    <button type="button" wire:click="save" class="{{ $btnPrimary }}">Save</button>
                                    <button type="button" wire:click="cancelEdit" class="{{ $btn }}">Cancel</button>
                                </td>
                            @else
                                <td class="px-5 py-3 font-semibold text-erp-ink">{{ $t->name }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ number_format((int) $t->price) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums">{{ number_format($used) }}</td>
                                <td class="px-3 py-3">
                                    <span class="rounded-full px-2 py-0.5 text-xs font-bold {{ (int) $t->status === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-erp-mute' }}">{{ (int) $t->status === 1 ? 'Active' : 'Inactive' }}</span>
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap space-x-3">
                                    <button type="button" wire:click="edit({{ $t->id }})" class="text-xs font-bold text-erp hover:underline">Edit</button>
                                    <button type="button" wire:click="toggle({{ $t->id }})" class="text-xs font-bold text-erp hover:underline">{{ (int) $t->status === 1 ? 'Make inactive' : 'Make active' }}</button>
                                    @if ($used === 0)
                                        <button type="button" wire:click="delete({{ $t->id }})" wire:confirm="Delete service type &quot;{{ $t->name }}&quot;?" class="text-xs font-bold text-rose-600 hover:underline">Delete</button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-sm text-erp-mute">No service types yet. Add one above.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
